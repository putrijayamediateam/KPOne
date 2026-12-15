<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * PNL-MED-2 (owner, 15 Dec 2026): a Panel Officer matches each Panel line once to one of our catalogue medicines, or
 * marks it as not a medicine (owner: non-medicine lines are kept and marked here). The match belongs to the Panel, not
 * the month, so next month's list is already matched. One transaction, actor lock, match row lock, lock_version (0 for a
 * line not matched yet), and a values-free audit record (ids and kinds only).
 */
final class PanelMedicineMatchService
{
    public const CHANGED = 'Someone has just matched this line. Reload and check it.';

    public function __construct(private TransactionalActorAuthority $authority, private AuditRecorder $audit) {}

    /** @param array<string, mixed> $a */
    public function save(User $actor, PanelMedicineList $routeList, array $a): PanelMedicineMatch
    {
        Validator::make($a, [
            'expected_branch_id' => ['required', 'integer', 'min:1'],
            'key' => ['required', 'string', 'max:400'],
            'kind' => ['required', Rule::in(PanelMedicineMatch::KINDS)],
            'medicine' => ['nullable', 'required_if:kind,medicine', 'uuid'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ], ['medicine.required_if' => 'Choose one of our medicines.', 'kind.in' => 'Choose a medicine or mark the line as not a medicine.'])->validate();
        $kind = (string) $a['kind'];

        try {
            return DB::transaction(function () use ($actor, $routeList, $a, $kind): PanelMedicineMatch {
                $branch = $this->authority->branch($actor, $a['expected_branch_id']);
                $actor = $this->authority->lock($actor, $branch, PanelMedicineListService::PROPOSE);
                $list = PanelMedicineList::query()->whereKey($routeList->id)->where('organisation_id', $actor->organisation_id)->firstOrFail();
                $line = $this->line($list, (string) $a['key']);
                $medicineId = null;
                if ($kind === 'medicine') {
                    $medicineId = MedicineCatalogueItem::query()->where('public_id', (string) $a['medicine'])
                        ->where('organisation_id', $actor->organisation_id)->where('is_active', true)->value('id');
                    if ($medicineId === null) {
                        throw ValidationException::withMessages(['medicine' => 'Choose an active medicine from our catalogue.']);
                    }
                }
                $match = PanelMedicineMatch::query()->where('panel_id', $list->panel_id)->where('match_key', $a['key'])->lockForUpdate()->first();
                if ($match === null) {
                    if ((int) $a['lock_version'] !== 0) {
                        throw ValidationException::withMessages(['match' => self::CHANGED]);
                    }
                    $match = new PanelMedicineMatch;
                    $match->forceFill([
                        'organisation_id' => $actor->organisation_id, 'panel_id' => $list->panel_id, 'match_key' => (string) $a['key'],
                        'panel_name' => $line, 'kind' => $kind, 'medicine_catalogue_item_id' => $medicineId,
                        'matched_by_user_id' => $actor->id, 'lock_version' => 1,
                    ])->save();
                    $this->audit->record('panel_medicine_match.saved', $match, ['panel_id' => $list->panel_id, 'kind' => $kind, 'medicine_catalogue_item_id' => $medicineId], $actor, $branch);

                    return $match;
                }
                if ($match->kind === $kind && $match->medicine_catalogue_item_id === $medicineId) {
                    return $match; // The same choice again: nothing changes.
                }
                if ($match->lock_version !== (int) $a['lock_version']) {
                    throw ValidationException::withMessages(['match' => self::CHANGED]);
                }
                $before = ['kind' => $match->kind, 'medicine_catalogue_item_id' => $match->medicine_catalogue_item_id];
                $match->forceFill(['kind' => $kind, 'medicine_catalogue_item_id' => $medicineId, 'matched_by_user_id' => $actor->id, 'lock_version' => $match->lock_version + 1])->save();
                $this->audit->record('panel_medicine_match.changed', $match, ['panel_id' => $list->panel_id, 'kind' => $kind, 'medicine_catalogue_item_id' => $medicineId, 'previous' => $before], $actor, $branch);

                return $match;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['match' => self::CHANGED]);
        }
    }

    /**
     * Our active medicines whose name or code holds the words typed, for the match picker (at most 10).
     *
     * @return list<array{id: string, code: string, name: string, strength: string|null}>
     */
    public function search(User $actor, string $query): array
    {
        $words = array_slice(array_filter(preg_split('/\s+/u', mb_strtolower(trim($query))) ?: [], fn (string $w): bool => mb_strlen($w) >= 2), 0, 4);
        if ($words === []) {
            return [];
        }
        $q = MedicineCatalogueItem::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true);
        foreach ($words as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(display_name) LIKE ?', [$like])->orWhereRaw('LOWER(code) LIKE ?', [$like]));
        }

        return array_values($q->orderBy('display_name')->limit(10)->get(['public_id', 'code', 'display_name', 'strength_text'])
            ->map(fn (MedicineCatalogueItem $m): array => self::shape($m))->all());
    }

    /**
     * Up to three of our medicines that look like the Panel line: same first word of the generic or product name, and
     * the same strength first.
     *
     * shortcut: one query per line shown (at most 25 on a page); batch it if the To match page feels slow.
     *
     * @return list<array{id: string, code: string, name: string, strength: string|null}>
     */
    public function suggest(int $organisationId, string $name, ?string $generic, ?string $strength): array
    {
        $word = null;
        foreach ([$generic, $name] as $text) {
            foreach (preg_split('/[^\pL]+/u', mb_strtolower((string) $text)) ?: [] as $token) {
                if (mb_strlen($token) >= 4) {
                    $word = $token;
                    break 2;
                }
            }
        }
        if ($word === null) {
            return [];
        }
        $candidates = MedicineCatalogueItem::query()->where('organisation_id', $organisationId)->where('is_active', true)
            ->whereRaw('LOWER(display_name) LIKE ?', ['%'.addcslashes($word, '%_\\').'%'])
            ->orderBy('display_name')->limit(15)->get(['public_id', 'code', 'display_name', 'strength_text']);
        $digits = preg_replace('/[^0-9.]+/', '', (string) $strength);
        $scored = $candidates->map(function (MedicineCatalogueItem $m) use ($digits): array {
            $own = preg_replace('/[^0-9.]+/', '', $m->strength_text.' '.$m->display_name);

            return [$digits !== '' && str_contains((string) $own, $digits) ? 1 : 0, $m];
        })->sortByDesc(fn (array $pair): int => $pair[0])->take(3);

        return array_values($scored->map(fn (array $pair): array => self::shape($pair[1]))->all());
    }

    /** @return array{id: string, code: string, name: string, strength: string|null} */
    public static function shape(MedicineCatalogueItem $m): array
    {
        return ['id' => (string) $m->public_id, 'code' => (string) $m->code, 'name' => (string) $m->display_name, 'strength' => $m->strength_text];
    }

    /** The Panel's own name for the line behind this key, which must be a line of this list. */
    private function line(PanelMedicineList $list, string $key): string
    {
        $rules = PanelMedicineRule::query()->where('panel_medicine_list_id', $list->id)->select(['panel_code', 'name', 'strength'])->distinct()->cursor();
        foreach ($rules as $rule) {
            if (PanelMedicineMatch::keyFor($rule->panel_code, $rule->name, $rule->strength) === $key) {
                return mb_substr(trim($rule->name.' '.($rule->strength ?? '')), 0, 300);
            }
        }
        throw ValidationException::withMessages(['key' => 'This line is not on this list. Reload the page.']);
    }
}
