<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Services\PanelPriceProposalService;
use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * PNL-MED-1 (owner, 15 Dec 2026; docs/teams/panel/PANEL-MEDICINE-RULES-DESIGN.md): each Panel's monthly medicine list.
 *
 * A Panel Officer (panel.prices.propose.organisation) starts a draft for a Panel and month, uploads one CSV per sheet
 * (an upload replaces that sheet), and sends it for approval. A Finance Officer or the Director
 * (panel.prices.approve.organisation) who did not start, upload to or send the list approves it from an effective date
 * or rejects it with a reason. One open list per Panel. Every change: one transaction, actor then list row lock,
 * lock_version, and a values-free audit record (ids, sheet keys and counts only).
 */
final class PanelMedicineListService
{
    public const PROPOSE = PanelPriceProposalService::PROPOSE_PERMISSION;

    public const APPROVE = PanelPriceProposalService::APPROVE_PERMISSION;

    public const CHANGED = 'This list has changed. Reload and review it again.';

    public function __construct(private TransactionalActorAuthority $authority, private AuditRecorder $audit) {}

    /** @param array<string, mixed> $a */
    public function create(User $actor, array $a): PanelMedicineList
    {
        Validator::make($a, [
            'expected_branch_id' => ['required', 'integer', 'min:1'],
            'panel' => ['required', 'integer', 'min:1'],
            'month' => ['required', 'date_format:Y-m'],
            'idempotency_key' => ['required', 'uuid'],
        ], ['month.date_format' => 'Choose the month of the list.'])->validate();
        $month = CarbonImmutable::createFromFormat('Y-m-d', $a['month'].'-01')->startOfDay();
        $hash = hash('sha256', json_encode([(int) $a['panel'], $month->toDateString()], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($actor, $a, $month, $hash): PanelMedicineList {
                [$actor, $branch] = $this->actor($actor, $a, self::PROPOSE);
                $existing = PanelMedicineList::query()->where('organisation_id', $actor->organisation_id)
                    ->where('created_by_user_id', $actor->id)->where('idempotency_key', $a['idempotency_key'])->first();
                if ($existing !== null) {
                    if ($existing->payload_hash !== $hash) {
                        throw ValidationException::withMessages(['list' => 'This request key was already used with different details.']);
                    }

                    return $existing;
                }
                $panel = Panel::query()->whereKey((int) $a['panel'])->where('organisation_id', $actor->organisation_id)->where('is_active', true)->lockForUpdate()->first();
                if ($panel === null) {
                    throw ValidationException::withMessages(['panel' => 'Choose an active Panel.']);
                }
                if (PanelMedicineList::query()->where('panel_id', $panel->id)->whereIn('status', ['draft', 'waiting'])->exists()) {
                    throw ValidationException::withMessages(['panel' => $panel->name.' already has a list in progress. Finish or discard it first.']);
                }
                $list = new PanelMedicineList;
                $list->forceFill([
                    'public_id' => (string) Str::uuid(),
                    'organisation_id' => $actor->organisation_id,
                    'panel_id' => $panel->id,
                    'list_month' => $month,
                    'status' => 'draft',
                    'created_by_user_id' => $actor->id,
                    'idempotency_key' => $a['idempotency_key'],
                    'payload_hash' => $hash,
                    'lock_version' => 1,
                ])->save();
                $this->audit->record('panel_medicine_list.created', $list, ['panel_id' => $panel->id, 'list_month' => $month->toDateString()], $actor, $branch);

                return $list;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            // Two people started a list for the same Panel at once; the first one won.
            throw ValidationException::withMessages(['panel' => 'This Panel already has a list in progress. Reload the page.']);
        }
    }

    /**
     * Reads the CSV before any lock, then replaces the sheet's lines in one transaction. The same file for the same
     * sheet again changes nothing.
     *
     * @param  array<string, mixed>  $a
     */
    public function upload(User $actor, PanelMedicineList $routeList, array $a, mixed $file): PanelMedicineList
    {
        Validator::make([...$a, 'file' => $file], [
            'expected_branch_id' => ['required', 'integer', 'min:1'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'sheet' => ['required', 'string', Rule::in(PanelMedicineFormats::keys())],
            'file' => ['required', 'file', 'max:'.intdiv(PanelMedicineCsv::MAX_BYTES, 1024), 'mimes:csv,txt'],
        ], [
            'sheet.in' => 'Choose which sheet this file is.',
            'file.required' => 'Choose a CSV file.', 'file.file' => 'Choose a CSV file.', 'file.mimes' => 'Choose a CSV file.',
            'file.max' => 'The file is over 5 MB. Split the sheet and ask for help.',
        ])->validate();
        /** @var UploadedFile $file */
        $content = (string) file_get_contents($file->getRealPath());
        $checksum = hash('sha256', $content);
        $rows = PanelMedicineCsv::read($content, (string) $a['sheet']);
        $fileName = mb_substr(trim((string) preg_replace('/[^\pL\pN ._()-]+/u', '_', $file->getClientOriginalName())), 0, 200) ?: 'upload.csv';

        return DB::transaction(function () use ($actor, $routeList, $a, $rows, $checksum, $fileName): PanelMedicineList {
            [$actor, $branch] = $this->actor($actor, $a, self::PROPOSE);
            $list = $this->lockList($actor, $routeList);
            $sheet = (string) $a['sheet'];
            $current = PanelMedicineListSheet::query()->where('panel_medicine_list_id', $list->id)->where('sheet', $sheet)->lockForUpdate()->first();
            if ($list->status === 'draft' && $current !== null && $current->checksum === $checksum) {
                return $list; // The same file again: nothing changes.
            }
            $this->assertState($list, 'draft', (int) $a['lock_version']);
            PanelMedicineRule::query()->where('panel_medicine_list_id', $list->id)->where('sheet', $sheet)->delete();
            foreach (array_chunk($rows, 500) as $chunk) {
                PanelMedicineRule::query()->insert(array_map(static fn (array $r): array => [
                    'panel_medicine_list_id' => $list->id,
                    'sheet' => $sheet,
                    'row_key' => $r['row_key'],
                    'line' => $r['line'],
                    'panel_code' => $r['panel_code'] ?? null,
                    'name' => $r['name'] ?? '',
                    'generic_name' => $r['generic_name'] ?? null,
                    'strength' => $r['strength'] ?? null,
                    'unit' => $r['unit'] ?? null,
                    'diagnosis' => $r['diagnosis'] ?? null,
                    'diagnosis_code' => $r['diagnosis_code'] ?? null,
                    'price_limit_sen' => $r['price_limit_sen'] ?? null,
                    'max_quantity' => $r['max_quantity'] ?? null,
                    'qty_ordinary_chronic' => $r['qty_ordinary_chronic'] ?? null,
                    'qty_ordinary_non_chronic' => $r['qty_ordinary_non_chronic'] ?? null,
                    'qty_vip_chronic' => $r['qty_vip_chronic'] ?? null,
                    'qty_vip_non_chronic' => $r['qty_vip_non_chronic'] ?? null,
                    'claim_limit_sen' => $r['claim_limit_sen'] ?? null,
                    'is_supplement' => $r['is_supplement'] ?? false,
                    'details' => json_encode((object) $r['details'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ], $chunk));
            }
            $current ??= new PanelMedicineListSheet;
            $current->forceFill([
                'panel_medicine_list_id' => $list->id, 'sheet' => $sheet, 'file_name' => $fileName, 'checksum' => $checksum,
                'row_count' => count($rows), 'uploaded_by_user_id' => $actor->id, 'uploaded_at' => now()->utc(),
            ])->save();
            $list->forceFill(['lock_version' => $list->lock_version + 1])->save();
            $this->audit->record('panel_medicine_list.sheet_uploaded', $list, ['sheet' => $sheet, 'row_count' => count($rows)], $actor, $branch);

            return $list;
        }, 3);
    }

    /** @param array<string, mixed> $a */
    public function submit(User $actor, PanelMedicineList $routeList, array $a): PanelMedicineList
    {
        return $this->change($actor, $routeList, $a, self::PROPOSE, 'draft', function (PanelMedicineList $list, User $actor): array {
            if (! PanelMedicineListSheet::query()->where('panel_medicine_list_id', $list->id)->exists()) {
                throw ValidationException::withMessages(['list' => 'Upload at least one sheet before sending the list.']);
            }

            return [['status' => 'waiting', 'submitted_by_user_id' => $actor->id, 'submitted_at' => now()->utc()], 'panel_medicine_list.submitted', []];
        });
    }

    /**
     * The person who sent it takes it back to draft, to upload a corrected sheet.
     *
     * @param  array<string, mixed>  $a
     */
    public function withdraw(User $actor, PanelMedicineList $routeList, array $a): PanelMedicineList
    {
        return $this->change($actor, $routeList, $a, self::PROPOSE, 'waiting', function (PanelMedicineList $list, User $actor): array {
            if ($list->submitted_by_user_id !== $actor->id) {
                throw ValidationException::withMessages(['list' => 'Only the person who sent this list can take it back.']);
            }

            return [['status' => 'draft', 'submitted_by_user_id' => null, 'submitted_at' => null], 'panel_medicine_list.withdrawn', []];
        });
    }

    /** @param array<string, mixed> $a */
    public function discard(User $actor, PanelMedicineList $routeList, array $a): PanelMedicineList
    {
        return $this->change($actor, $routeList, $a, self::PROPOSE, 'draft', fn (): array => [['status' => 'discarded'], 'panel_medicine_list.discarded', []]);
    }

    /** @param array<string, mixed> $a */
    public function approve(User $actor, PanelMedicineList $routeList, array $a): PanelMedicineList
    {
        Validator::make($a, ['effective_from' => ['required', 'date_format:Y-m-d']], ['effective_from.*' => 'Choose the date the list applies from.'])->validate();

        return $this->change($actor, $routeList, $a, self::APPROVE, 'waiting', function (PanelMedicineList $list, User $actor) use ($a): array {
            $this->assertNotPreparer($list, $actor);
            $from = CarbonImmutable::createFromFormat('Y-m-d', (string) $a['effective_from'])->startOfDay();
            $latest = PanelMedicineList::query()->where('panel_id', $list->panel_id)->where('status', 'approved')->max('effective_from');
            if ($latest !== null && $from->lte(CarbonImmutable::parse((string) $latest))) {
                throw ValidationException::withMessages(['effective_from' => 'The list in force applies from '.CarbonImmutable::parse((string) $latest)->format('j M Y').'. Choose a later date.']);
            }

            return [['status' => 'approved', 'effective_from' => $from, 'decided_by_user_id' => $actor->id, 'decided_at' => now()->utc()],
                'panel_medicine_list.approved', ['effective_from' => $from->toDateString()]];
        });
    }

    /** @param array<string, mixed> $a */
    public function reject(User $actor, PanelMedicineList $routeList, array $a): PanelMedicineList
    {
        $note = trim((string) preg_replace('/\s+/u', ' ', (string) ($a['note'] ?? '')));
        if (mb_strlen($note) < 3 || mb_strlen($note) > 500) {
            throw ValidationException::withMessages(['note' => 'Say why, 3 to 500 characters.']);
        }

        return $this->change($actor, $routeList, $a, self::APPROVE, 'waiting', function (PanelMedicineList $list, User $actor) use ($note): array {
            $this->assertNotPreparer($list, $actor);

            return [['status' => 'rejected', 'decided_by_user_id' => $actor->id, 'decided_at' => now()->utc(), 'decision_note' => $note], 'panel_medicine_list.rejected', []];
        });
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  callable(PanelMedicineList, User): array{0: array<string, mixed>, 1: string, 2: array<string, mixed>}  $decide
     */
    private function change(User $actor, PanelMedicineList $routeList, array $a, string $permission, string $from, callable $decide): PanelMedicineList
    {
        Validator::make($a, [
            'expected_branch_id' => ['required', 'integer', 'min:1'],
            'lock_version' => ['required', 'integer', 'min:1'],
        ])->validate();

        return DB::transaction(function () use ($actor, $routeList, $a, $permission, $from, $decide): PanelMedicineList {
            [$actor, $branch] = $this->actor($actor, $a, $permission);
            $list = $this->lockList($actor, $routeList);
            $this->assertState($list, $from, (int) $a['lock_version']);
            [$fields, $event, $metadata] = $decide($list, $actor);
            $list->forceFill([...$fields, 'lock_version' => $list->lock_version + 1])->save();
            $this->audit->record($event, $list, ['panel_id' => $list->panel_id, ...$metadata], $actor, $branch);

            return $list;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $a
     * @return array{User, Branch}
     */
    private function actor(User $actor, array $a, string $permission): array
    {
        $branch = $this->authority->branch($actor, $a['expected_branch_id'] ?? null);

        return [$this->authority->lock($actor, $branch, $permission), $branch];
    }

    private function lockList(User $actor, PanelMedicineList $routeList): PanelMedicineList
    {
        return PanelMedicineList::query()->whereKey($routeList->id)->where('organisation_id', $actor->organisation_id)->lockForUpdate()->firstOrFail();
    }

    private function assertState(PanelMedicineList $list, string $status, int $lockVersion): void
    {
        if ($list->status !== $status || $list->lock_version !== $lockVersion) {
            throw ValidationException::withMessages(['list' => self::CHANGED]);
        }
    }

    /** The approver is someone who did not start, upload to or send the list. */
    private function assertNotPreparer(PanelMedicineList $list, User $actor): void
    {
        $prepared = $list->created_by_user_id === $actor->id || $list->submitted_by_user_id === $actor->id
            || PanelMedicineListSheet::query()->where('panel_medicine_list_id', $list->id)->where('uploaded_by_user_id', $actor->id)->exists();
        if ($prepared) {
            throw ValidationException::withMessages(['list' => 'You prepared this list. Someone else must decide.']);
        }
    }
}
