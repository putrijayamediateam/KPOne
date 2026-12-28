<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\StaffAccessService;
use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Shared\Services\ReportCsv;
use App\Domain\Visit\Billing\Models\PanelClaim;
use App\Domain\Visit\Billing\Models\PanelClaimPayment;
use App\Domain\Visit\Billing\Models\PanelClaimPaymentReversal;
use App\Domain\Visit\Billing\Models\PanelRemittance;
use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PNL-3: record one Panel payment (remittance) and split it across several accepted claims of that Panel.
 * Each split is an ordinary claim payment linked to the remittance, so claim pages, the Panel summary and
 * Insights read the same evidence. The split must equal the payment; nothing is ever edited or deleted.
 */
final class PanelRemittanceService
{
    public const PERMISSION = 'panel.remittances.record.branch';

    public const MAX_SPLITS = 50;

    public const MAX_OPEN_CLAIMS = 200;

    private const PAYABLE = ['accepted', 'partially_accepted', 'partially_paid'];

    public function __construct(
        private BranchAccessService $branches,
        private TransactionalActorAuthority $authority,
        private AuditRecorder $audit,
        private StaffAccessService $staff,
        private PanelStatementService $statements,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(User $actor, array $query, int $page = 1): array
    {
        $filters = Validator::make($query, [
            'panel' => ['sometimes', 'nullable', 'string', 'max:80'],
            'statement' => ['sometimes', 'nullable', 'uuid'],
            'amount_col' => ['sometimes', 'nullable', 'string', 'max:3'],
            'claim_col' => ['sometimes', 'nullable', 'string', 'max:3'],
            'invoice_col' => ['sometimes', 'nullable', 'string', 'max:3'],
            'member_col' => ['sometimes', 'nullable', 'string', 'max:3'],
        ])->valid() + $this->listFilters($query);

        return DB::transaction(function () use ($actor, $filters, $page, $query): array {
            $branch = $this->branches->activeBranch($actor);
            abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);
            $actor = $this->authority->lock($actor, $branch, self::PERMISSION);
            $today = CarbonImmutable::now($branch->timezone);
            $panel = ($filters['panel'] ?? '') === '' ? null : Panel::query()
                ->where('organisation_id', $actor->organisation_id)->where('code', (string) $filters['panel'])->first();

            $openClaims = $panel === null ? [] : $this->openClaims($actor, $branch, $panel);
            // PNL-7: suggestions from an uploaded Panel statement. A column left out of the query is guessed from
            // the header names; an empty one means "not used".
            $statement = $panel === null || ($filters['statement'] ?? null) === null ? null : $this->statements->suggestions(
                $actor, $branch, $panel, (string) $filters['statement'], collect(['amount', 'claim', 'invoice', 'member'])
                    ->mapWithKeys(fn (string $key): array => [$key => array_key_exists($key.'_col', $query) ? (string) ($filters[$key.'_col'] ?? '') : null])->all());
            // Page 8: the recorded payments list narrows by Panel pill, date and search; the pill counts and the
            // three totals read the same date and search filters.
            $listPanel = $this->listPanel($actor, $filters);
            $matching = $this->listQuery($actor, $branch, $filters, null);
            $reversedIds = DB::table('panel_claim_payment_reversals')->select('panel_remittance_id')
                ->where('organisation_id', $actor->organisation_id)->whereNotNull('panel_remittance_id');
            $counts = (clone $matching)->reorder()->groupBy('panel_id')->selectRaw('panel_id, count(*) as n')->pluck('n', 'panel_id');
            $shown = $this->listQuery($actor, $branch, $filters, $listPanel);
            $live = (clone $shown)->reorder()->whereNotIn('id', $reversedIds);
            $history = (clone $shown)->paginate(20, ['*'], 'page', $page);
            $remittanceIds = array_values(array_map(static fn ($id): int => (int) $id, $history->getCollection()->pluck('id')->all()));
            $splits = DB::table('panel_claim_payments as p')
                ->join('panel_claims as c', function ($join): void {
                    $join->on('c.id', '=', 'p.panel_claim_id')->on('c.organisation_id', '=', 'p.organisation_id')->on('c.branch_id', '=', 'p.branch_id');
                })
                ->where('p.organisation_id', $actor->organisation_id)->where('p.branch_id', $branch->id)
                ->whereIn('p.panel_remittance_id', $remittanceIds)
                ->orderBy('c.id')
                ->get(['p.panel_remittance_id', 'p.amount_sen', 'c.id as claim_id', 'c.public_id', 'c.invoice_number', 'c.patient_name_snapshot'])
                ->groupBy('panel_remittance_id');
            $panelNames = DB::table('panels')->where('organisation_id', $actor->organisation_id)
                ->whereIn('id', $history->getCollection()->pluck('panel_id')->all())->pluck('name', 'id');
            $reversed = DB::table('panel_claim_payment_reversals')->where('organisation_id', $actor->organisation_id)
                ->whereIn('panel_remittance_id', $remittanceIds)->orderBy('id')->pluck('reason_code', 'panel_remittance_id');
            $advices = DB::table('panel_remittance_advices')->where('organisation_id', $actor->organisation_id)
                ->whereIn('panel_remittance_id', $remittanceIds)->get(['panel_remittance_id', 'original_name', 'mime_type'])->keyBy('panel_remittance_id');
            // Staff names follow the staff-directory visibility rule (owner BIL-2 decision); others read "Staff member".
            $recorders = $this->staff->visibleUsers($actor)
                ->whereIn('id', $history->getCollection()->pluck('recorded_by_user_id')->filter()->unique()->values()->all())->pluck('name', 'id');

            return [
                'branch' => ['id' => $branch->id, 'name' => $branch->name, 'today' => $today->toDateString()],
                // Active Panels, plus any archived Panel that still has accepted claims waiting for payment here.
                'panels' => DB::table('panels')->where('organisation_id', $actor->organisation_id)
                    ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $panel?->id)
                        ->orWhereIn('id', PanelClaim::query()->select('panel_id')->where('organisation_id', $actor->organisation_id)
                            ->where('branch_id', $branch->id)->whereIn('status', self::PAYABLE)))
                    ->orderBy('name')->get(['code', 'name'])
                    ->map(static fn ($row): array => ['code' => (string) $row->code, 'name' => (string) $row->name])->all(),
                'filters' => ['panel' => $panel->code ?? ''],
                'maxSplits' => self::MAX_SPLITS,
                'statement' => $statement,
                'statementLimits' => ['maxRows' => PanelStatementService::MAX_ROWS, 'retentionDays' => PanelStatementService::RETENTION_DAYS],
                'canReverse' => $actor->can(PanelPaymentCorrectionService::PERMISSION),
                'reasons' => collect(PanelPaymentCorrectionService::REASONS)->map(static fn (string $label, string $code): array => ['code' => $code, 'label' => $label])->values()->all(),
                'owed' => $this->owed($actor, $branch),
                'list' => [
                    'panel' => $listPanel->code ?? '',
                    'dates' => $filters['dates'],
                    'from' => $filters['from'],
                    'to' => $filters['to'],
                    'q' => $filters['q'],
                    'counts' => DB::table('panels')->where('organisation_id', $actor->organisation_id)
                        ->whereIn('id', $counts->keys()->all())->orderBy('name')->get(['id', 'code', 'name'])
                        ->map(static fn ($row): array => ['code' => (string) $row->code, 'name' => (string) $row->name, 'count' => (int) $counts[$row->id]])->all(),
                    'all' => (int) $counts->sum(),
                    'payments' => (clone $live)->count(),
                    'totalSen' => (int) (clone $live)->sum('amount_sen'),
                    'reversed' => (clone $shown)->reorder()->whereIn('id', $reversedIds)->count(),
                ],
                'openClaims' => array_slice($openClaims, 0, self::MAX_OPEN_CLAIMS),
                'openClaimsTruncated' => count($openClaims) > self::MAX_OPEN_CLAIMS,
                'remittances' => [
                    'data' => $history->getCollection()->map(fn (PanelRemittance $remittance): array => [
                        'publicId' => $remittance->public_id,
                        'number' => self::number($remittance->id),
                        'panelName' => (string) ($panelNames[$remittance->panel_id] ?? ''),
                        'advice' => $advices->has($remittance->id) ? [
                            'name' => (string) $advices[$remittance->id]->original_name,
                            'type' => $advices[$remittance->id]->mime_type === 'application/pdf' ? 'pdf' : 'image',
                        ] : null,
                        'mine' => $remittance->recorded_by_user_id === $actor->id,
                        'reversedReason' => $reversed->has($remittance->id)
                            ? (PanelPaymentCorrectionService::REASONS[(string) $reversed[$remittance->id]] ?? 'Other') : null,
                        'amountSen' => $remittance->amount_sen,
                        'receivedDate' => $remittance->received_at->setTimezone($branch->timezone)->format('j M Y'),
                        'reference' => $remittance->reference,
                        'recordedBy' => (string) ($recorders[$remittance->recorded_by_user_id] ?? 'Staff member'),
                        'reversed' => $reversed->has($remittance->id),
                        'splits' => collect($splits->get($remittance->id, []))->map(static fn ($row): array => [
                            'claimNo' => (string) $row->claim_id,
                            'invoiceNumber' => (string) $row->invoice_number,
                            'patientName' => (string) $row->patient_name_snapshot,
                            'amountSen' => (int) $row->amount_sen,
                        ])->values()->all(),
                    ])->all(),
                    'total' => $history->total(),
                    'currentPage' => $history->currentPage(),
                    'lastPage' => $history->lastPage(),
                ],
            ];
        });
    }

    /** The payment number staff read on screen and in the CSV, from its internal id. */
    public static function number(int $id): string
    {
        return 'PP-'.str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{list: string, dates: string, from: string, to: string, q: string}
     */
    private function listFilters(array $query): array
    {
        $f = Validator::make($query, [
            'list' => ['sometimes', 'nullable', 'string', 'max:80'],
            'dates' => ['sometimes', 'nullable', 'in:all,this_month,last_month,custom'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ])->valid();
        $dates = (string) ($f['dates'] ?? 'all');
        $from = (string) ($f['from'] ?? '');
        $to = (string) ($f['to'] ?? '');
        if ($dates === 'custom' && ($from === '' || $to === '' || $from > $to)) {
            $dates = 'all';
        }

        return ['list' => (string) ($f['list'] ?? ''), 'dates' => $dates, 'from' => $dates === 'custom' ? $from : '', 'to' => $dates === 'custom' ? $to : '', 'q' => trim((string) ($f['q'] ?? ''))];
    }

    /** @param array<string, mixed> $filters */
    private function listPanel(User $actor, array $filters): ?Panel
    {
        return ($filters['list'] ?? '') === '' ? null : Panel::query()->where('organisation_id', $actor->organisation_id)
            ->where('code', (string) $filters['list'])->first();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<PanelRemittance>
     */
    private function listQuery(User $actor, Branch $branch, array $filters, ?Panel $panel): Builder
    {
        $query = PanelRemittance::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->orderByDesc('received_at')->orderByDesc('id');
        if ($panel !== null) {
            $query->where('panel_id', $panel->id);
        }
        $today = CarbonImmutable::now($branch->timezone);
        [$start, $end] = match ($filters['dates']) {
            'this_month' => [$today->startOfMonth(), $today->endOfMonth()],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            'custom' => [CarbonImmutable::parse((string) $filters['from'], $branch->timezone)->startOfDay(), CarbonImmutable::parse((string) $filters['to'], $branch->timezone)->endOfDay()],
            default => [null, null],
        };
        if ($start !== null && $end !== null) {
            $query->whereBetween('received_at', [$start->utc(), $end->utc()]);
        }
        $q = (string) $filters['q'];
        if ($q !== '') {
            // A payment reference, a payment number (PP-0011 or 11) or a claim number it was split across.
            $number = preg_match('/\A(?:PP-?)?0*([0-9]{1,12})\z/i', $q, $m) === 1 ? (int) $m[1] : null;
            $query->where(function ($w) use ($q, $number, $actor): void {
                $w->whereRaw('lower(reference) like ?', ['%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], strtolower($q)).'%']);
                if ($number !== null) {
                    $w->orWhere('id', $number)->orWhereIn('id', PanelClaimPayment::query()->select('panel_remittance_id')
                        ->where('organisation_id', $actor->organisation_id)->where('panel_claim_id', $number)->whereNotNull('panel_remittance_id'));
                }
            });
        }

        return $query;
    }

    /**
     * Page 8 "Still owed by each Panel": each active Panel's accepted claims at this branch not fully paid yet.
     *
     * @return list<array{code: string, name: string, claims: int, owedSen: int}>
     */
    private function owed(User $actor, Branch $branch): array
    {
        $received = '(select coalesce(sum(p.amount_sen), 0) from panel_claim_payments p where p.panel_claim_id = panel_claims.id and p.organisation_id = panel_claims.organisation_id and p.branch_id = panel_claims.branch_id and '.PanelClaimPaymentReversal::NOT_REVERSED_P.')';
        $open = PanelClaim::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->whereIn('status', self::PAYABLE)->whereNotNull('accepted_amount_sen')->whereRaw("accepted_amount_sen > {$received}")
            ->groupBy('panel_id')->selectRaw("panel_id, count(*) as claims, sum(accepted_amount_sen - {$received}) as owed")
            ->get()->keyBy('panel_id');

        return array_values(DB::table('panels')->where('organisation_id', $actor->organisation_id)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $open->keys()->all()))
            ->orderBy('name')->get(['id', 'code', 'name'])
            ->map(static fn ($row): array => [
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'claims' => (int) ($open[$row->id]->claims ?? 0),
                'owedSen' => (int) ($open[$row->id]->owed ?? 0),
            ])->all());
    }

    /**
     * Page 8: the recorded payments that match the list filters, as CSV. Each download is audited with its filters
     * and row count only.
     *
     * @param  array<string, mixed>  $query
     */
    public function csv(User $actor, array $query): string
    {
        $filters = $this->listFilters($query);

        return DB::transaction(function () use ($actor, $filters): string {
            $branch = $this->branches->activeBranch($actor);
            abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);
            $actor = $this->authority->lock($actor, $branch, self::PERMISSION);
            $panel = $this->listPanel($actor, $filters);
            $rows = $this->listQuery($actor, $branch, $filters, $panel)->limit(ReportCsv::MAX_ROWS + 1)->get();
            $ids = $rows->pluck('id')->all();
            $claims = DB::table('panel_claim_payments')->where('organisation_id', $actor->organisation_id)
                ->whereIn('panel_remittance_id', $ids)->orderBy('panel_claim_id')->get(['panel_remittance_id', 'panel_claim_id'])
                ->groupBy('panel_remittance_id');
            $names = DB::table('panels')->where('organisation_id', $actor->organisation_id)->whereIn('id', $rows->pluck('panel_id')->all())->pluck('name', 'id');
            $reversed = DB::table('panel_claim_payment_reversals')->where('organisation_id', $actor->organisation_id)
                ->whereIn('panel_remittance_id', $ids)->distinct()->pluck('panel_remittance_id')->flip();
            $advices = DB::table('panel_remittance_advices')->where('organisation_id', $actor->organisation_id)
                ->whereIn('panel_remittance_id', $ids)->pluck('panel_remittance_id')->flip();
            $recorders = $this->staff->visibleUsers($actor)->whereIn('id', $rows->pluck('recorded_by_user_id')->unique()->values()->all())->pluck('name', 'id');
            $csv = ReportCsv::encode(
                ['Payment', 'Reference', 'Panel', 'Date received', 'Amount (RM)', 'Claims', 'Remittance advice', 'Recorded by', 'Status'],
                array_values($rows->map(fn (PanelRemittance $r): array => [
                    self::number($r->id),
                    (string) $r->reference,
                    (string) ($names[$r->panel_id] ?? ''),
                    $r->received_at->setTimezone($branch->timezone)->toDateString(),
                    ReportCsv::money($r->amount_sen),
                    collect($claims->get($r->id, []))->pluck('panel_claim_id')->map(fn ($id): string => (string) $id)->implode(' '),
                    $advices->has($r->id) ? 'Attached' : 'Not attached',
                    (string) ($recorders[$r->recorded_by_user_id] ?? 'Staff member'),
                    $reversed->has($r->id) ? 'Reversed' : 'Recorded',
                ])->all()),
                [['KPJaya Panel payments'], ['Branch', $branch->name], ['Panel', $panel->name ?? 'All Panels'], ['Dates', $filters['dates'] === 'custom' ? $filters['from'].' to '.$filters['to'] : str_replace('_', ' ', $filters['dates'])]],
            );
            $this->audit->record('panel_remittances.exported', null, [
                'row_count' => $rows->count(),
                'panel_filtered' => $panel !== null,
                'dates' => $filters['dates'],
                'searched' => $filters['q'] !== '',
            ], $actor, $branch);

            return $csv;
        });
    }

    /** @return list<array<string, mixed>> */
    private function openClaims(User $actor, Branch $branch, Panel $panel): array
    {
        $received = '(select coalesce(sum(p.amount_sen), 0) from panel_claim_payments p where p.panel_claim_id = panel_claims.id and p.organisation_id = panel_claims.organisation_id and p.branch_id = panel_claims.branch_id and '.PanelClaimPaymentReversal::NOT_REVERSED_P.')';

        return array_values(PanelClaim::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->where('panel_id', $panel->id)->whereIn('status', self::PAYABLE)->whereNotNull('accepted_amount_sen')
            ->whereRaw("accepted_amount_sen > {$received}")
            ->select('panel_claims.*')->selectRaw("{$received} as received_sen")
            ->orderBy('visit_date')->orderBy('id')->limit(self::MAX_OPEN_CLAIMS + 1)->get()
            ->map(static fn (PanelClaim $claim): array => [
                'publicId' => $claim->public_id,
                'claimNo' => (string) $claim->id,
                'invoiceNumber' => $claim->invoice_number,
                'patientName' => $claim->patient_name_snapshot,
                'visitDate' => $claim->visit_date->format('j M Y'),
                'acceptedSen' => (int) $claim->accepted_amount_sen,
                'receivedSen' => (int) $claim->getAttribute('received_sen'),
                'outstandingSen' => (int) $claim->accepted_amount_sen - (int) $claim->getAttribute('received_sen'),
            ])->values()->all());
    }

    /** @param array<string, mixed> $a */
    public function record(User $actor, array $a): PanelRemittance
    {
        // Claim ids are compared in lower case everywhere (the database compares UUIDs case-insensitively).
        if (is_array($a['splits'] ?? null)) {
            $a['splits'] = array_map(static fn (mixed $split): mixed => is_array($split) && is_string($split['claim'] ?? null)
                ? ['claim' => strtolower($split['claim'])] + $split : $split, $a['splits']);
        }
        Validator::make($a, [
            'expected_branch_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'],
            'panel' => ['required', 'string', 'max:80'],
            'amount_sen' => ['required'],
            'received_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100', 'regex:/\A[A-Za-z0-9 ._\/-]+\z/'],
            'splits' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_SPLITS],
            'splits.*' => ['required', 'array:claim,amount_sen'],
            'splits.*.claim' => ['required', 'uuid', 'distinct'],
            'splits.*.amount_sen' => ['required'],
        ], [
            'splits.required' => 'Enter how much of the payment goes to at least one claim.',
            'splits.min' => 'Enter how much of the payment goes to at least one claim.',
            'splits.max' => 'Split one payment across at most '.self::MAX_SPLITS.' claims.',
            'splits.*.claim.distinct' => 'A claim appears twice in the split.',
        ])->validate();
        $amount = ExactMoney::sen($a['amount_sen']);
        if ($amount < 1) {
            throw ValidationException::withMessages(['amount_sen' => 'A Panel payment must be positive.']);
        }
        /** @var list<array{claim: string, amount_sen: mixed}> $requested */
        $requested = $a['splits'];
        $splits = [];
        foreach ($requested as $index => $split) {
            $part = ExactMoney::sen($split['amount_sen'], "splits.{$index}.amount_sen");
            if ($part < 1) {
                throw ValidationException::withMessages(["splits.{$index}.amount_sen" => 'Each split must be positive. Leave out claims that get nothing.']);
            }
            $splits[(string) $split['claim']] = $part;
        }
        if (array_sum($splits) !== $amount) {
            throw ValidationException::withMessages(['splits' => 'The split adds up to RM '.number_format(array_sum($splits) / 100, 2).', but the payment is RM '.number_format($amount / 100, 2).'. They must be equal.']);
        }
        $reference = ($a['reference'] ?? null) === null || trim((string) $a['reference']) === '' ? null : trim((string) $a['reference']);
        ksort($splits);

        try {
            return $this->recordLocked($actor, $a, $amount, $splits, $reference);
        } catch (UniqueConstraintViolationException $e) {
            // Two simultaneous submits with one key: the first one won. Return it only if it is the same payment.
            $existing = PanelRemittance::query()->where('organisation_id', $actor->organisation_id)
                ->where('idempotency_key', (string) $a['idempotency_key'])->first();
            if ($existing === null) {
                throw $e;
            }

            return $this->recordLocked($actor, $a, $amount, $splits, $reference);
        }
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, int>  $splits
     */
    private function recordLocked(User $actor, array $a, int $amount, array $splits, ?string $reference): PanelRemittance
    {
        return DB::transaction(function () use ($actor, $a, $amount, $splits, $reference): PanelRemittance {
            $branch = $this->authority->branch($actor, $a['expected_branch_id']);
            $actor = $this->authority->lock($actor, $branch, self::PERMISSION);
            $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $a['received_date'], $branch->timezone);
            if (! $date || $date->format('Y-m-d') !== $a['received_date'] || $date->toDateString() > CarbonImmutable::now($branch->timezone)->toDateString()) {
                throw ValidationException::withMessages(['received_date' => 'Enter the date the Panel paid, today or earlier.']);
            }
            $receivedAt = $date->setTime(12, 0)->utc();
            $hash = hash('sha256', json_encode([
                $branch->id, (string) $a['panel'], $amount, $receivedAt->toIso8601String(), $reference, $splits,
            ], JSON_THROW_ON_ERROR));

            $existing = PanelRemittance::query()->where('organisation_id', $actor->organisation_id)
                ->where('idempotency_key', $a['idempotency_key'])->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->branch_id !== $branch->id || $existing->payload_hash !== $hash) {
                    throw ValidationException::withMessages(['remittance' => 'This payment was already recorded with different details. Reload the page.']);
                }

                return $existing;
            }

            $panel = Panel::query()->where('organisation_id', $actor->organisation_id)->where('code', (string) $a['panel'])->first();
            if ($panel === null) {
                throw ValidationException::withMessages(['panel' => 'Choose a Panel.']);
            }
            // One lock order: claims by id.
            $claims = PanelClaim::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                ->whereIn('public_id', array_keys($splits))->orderBy('id')->lockForUpdate()->get();
            if ($claims->count() !== count($splits)) {
                throw ValidationException::withMessages(['splits' => 'A selected claim is no longer available at this branch. Reload the page.']);
            }
            $plan = [];
            foreach ($claims as $claim) {
                $part = $splits[$claim->public_id];
                if ($claim->panel_id !== $panel->id) {
                    throw ValidationException::withMessages(['splits' => 'Claim '.$claim->id.' is not a claim of '.$panel->name.'.']);
                }
                if (! in_array($claim->status, self::PAYABLE, true) || $claim->accepted_amount_sen === null) {
                    throw ValidationException::withMessages(['splits' => 'Claim '.$claim->id.' has no accepted amount waiting for payment.']);
                }
                $received = (int) $claim->receivedPayments()->sum('amount_sen');
                $outstanding = $claim->accepted_amount_sen - $received;
                if ($part > $outstanding) {
                    throw ValidationException::withMessages(['splits' => 'Claim '.$claim->id.': RM '.number_format($part / 100, 2).' is more than the RM '.number_format($outstanding / 100, 2).' still unpaid.']);
                }
                $plan[] = [$claim, $part, $received];
            }

            $remittance = new PanelRemittance;
            $remittance->forceFill([
                'public_id' => (string) Str::uuid(),
                'organisation_id' => $actor->organisation_id,
                'branch_id' => $branch->id,
                'panel_id' => $panel->id,
                'amount_sen' => $amount,
                'currency' => 'MYR',
                'reference' => $reference,
                'idempotency_key' => $a['idempotency_key'],
                'payload_hash' => $hash,
                'received_at' => $receivedAt,
                'recorded_by_user_id' => $actor->id,
            ])->save();

            foreach ($plan as [$claim, $part, $received]) {
                $payment = new PanelClaimPayment;
                $payment->forceFill([
                    'public_id' => (string) Str::uuid(),
                    'organisation_id' => $actor->organisation_id,
                    'branch_id' => $branch->id,
                    'panel_claim_id' => $claim->id,
                    'panel_remittance_id' => $remittance->id,
                    'amount_sen' => $part,
                    'currency' => 'MYR',
                    'reference' => $reference,
                    'idempotency_key' => (string) Str::uuid(),
                    'payload_hash' => hash('sha256', $hash.'|'.$claim->public_id),
                    'received_at' => $receivedAt,
                    'recorded_by_user_id' => $actor->id,
                ])->save();
                $claim->forceFill([
                    'status' => $received + $part === $claim->accepted_amount_sen ? 'paid' : 'partially_paid',
                    'lock_version' => $claim->lock_version + 1,
                ])->save();
                $this->audit->record('panel_claim.payment_received', $claim, [
                    'amount_sen' => $part,
                    'record_version' => $claim->lock_version,
                    'panel_remittance_id' => $remittance->id,
                ], $actor, $branch);
            }
            $this->audit->record('panel_remittance.recorded', $remittance, [
                'amount_sen' => $amount,
                'claim_count' => count($plan),
            ], $actor, $branch);

            return $remittance;
        }, 3);
    }
}
