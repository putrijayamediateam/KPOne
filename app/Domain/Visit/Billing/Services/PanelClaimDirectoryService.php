<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\StaffAccessService;
use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Patient\Services\WhatsAppNumber;
use App\Domain\Visit\Billing\Models\CoverageAllocation;
use App\Domain\Visit\Billing\Models\Invoice;
use App\Domain\Visit\Billing\Models\InvoiceLine;
use App\Domain\Visit\Billing\Models\PanelClaim;
use App\Domain\Visit\Billing\Models\PanelClaimPaymentReversal;
use App\Domain\Visit\Billing\Models\PanelClaimSnapshot;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineCodes;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type EligibleAllocationRow object{
 *     allocation_id: string,
 *     allocation_lock_version: int|string,
 *     panel_code: string,
 *     invoice_lock_version: int|string,
 *     amount_sen: int|string,
 *     panel_name_snapshot: string,
 *     invoice_number: string,
 *     invoice_total_sen: int|string,
 *     visit_number: string,
 *     visit_type: string,
 *     registered_at: string,
 *     reason: string,
 *     claim_due_days: int|string,
 *     claim_due_rule: string,
 *     claim_due_time: string|null,
 *     claim_due_offset: int|string|null,
 *     patient_name: string,
 *     doctor_name: string|null
 * }
 */
final class PanelClaimDirectoryService
{
    public function __construct(
        private BranchAccessService $branches,
        private TransactionalActorAuthority $authority,
        private AuditRecorder $audit,
        private StaffAccessService $staff,
    ) {}

    private const SUBMITTED = ['prepared', 'submitted', 'queried'];

    private const APPROVED = ['accepted', 'partially_accepted', 'partially_paid'];

    /**
     * Billing and Panel page 6 (owner, 23 Dec 2026): the list's pills are All, To do, Waiting for Panel, To be paid,
     * Done and Invoices. The older keys stay valid for links that still use them.
     */
    private const TABS = ['all', 'todo', 'waiting', 'to_be_paid', 'done', 'invoices', 'pending', 'overdue', 'submitted', 'approved', 'rejected', 'received'];

    /** PNL-28a: Pending (now Invoices) lists approved invoices with no claim; Overdue lists Prepared claims past the Panel's due date. */
    private const INVOICE_TABS = ['pending', 'invoices'];

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function search(User $actor, int $allocationsPage, int $claimsPage, array $filters = []): array
    {
        return DB::transaction(function () use ($actor, $allocationsPage, $claimsPage, $filters): array {
            [$actor, $branch] = $this->context($actor);
            $today = CarbonImmutable::now($branch->timezone);
            [$from, $to, $range] = $this->dateWindow($filters, $today);
            $base = fn () => $this->claimBase($actor, $branch, $from, $to);
            $invoices = fn (?string $state) => $this->eligibleQuery($actor, $branch, $filters, $today, $from, $to, $state);
            $tab = in_array($filters['tab'] ?? 'all', self::TABS, true) ? (string) ($filters['tab'] ?? 'all') : 'all';
            $onInvoices = in_array($tab, self::INVOICE_TABS, true);

            $overdueIds = $this->overdueClaimIds($base(), $branch, $today);
            $eligible = $invoices(null)
                ->orderBy('v.registered_at')->orderBy('c.id')
                ->paginate(20, ['*'], 'allocations_page', $allocationsPage);
            $claims = $this->applyListFilters($base(), $filters, $onInvoices ? 'all' : $tab, $overdueIds)
                ->orderByDesc('id')
                ->paginate(20, ['*'], 'claims_page', $claimsPage);
            $paymentRemarks = $this->latestPaymentReferences(array_values(array_map(static fn ($id): int => (int) $id, $claims->getCollection()->pluck('id')->all())), $actor, $branch);
            $latest = $this->latestEvents(array_values(array_map(static fn ($id): int => (int) $id, $claims->getCollection()->pluck('id')->all())), $actor, $branch);
            // Page 6: days since the last action on each listed claim, and whether its Panel's follow-up days have passed.
            $quiet = app(PanelClaimFollowUpService::class)->quietDays($actor->organisation_id, $branch->id, array_values($claims->getCollection()->all()));

            return [
                'branch' => ['id' => $branch->id, 'name' => $branch->name, 'today' => $today->toDateString()],
                'eligible' => [
                    'data' => $eligible->getCollection()->map(
                        /** @param EligibleAllocationRow $row */
                        fn ($row): array => $this->eligibleRow($row, $branch, $today),
                    )->all(),
                    'total' => $eligible->total(),
                    'currentPage' => $eligible->currentPage(),
                    'lastPage' => $eligible->lastPage(),
                ],
                // PNL-28a: every approved Panel share at this branch with no claim, whatever the list filters.
                'waiting' => app(PanelClaimEligibility::class)->query($actor->organisation_id, $branch->id)->count(),
                'summary' => $this->summary($base, $invoices, $overdueIds),
                'tabs' => $this->tabCounts($base, $invoices, $filters, $overdueIds),
                'panels' => DB::table('panels')->where('organisation_id', $actor->organisation_id)->where('is_active', true)->orderBy('name')->pluck('name')->all(),
                // Claims per Panel in the chosen date window (all statuses), for the left rail.
                // Claims list detail panel: a short read of the chosen claim, same branch scope as the list. No identity fields.
                'selected' => $this->selectedClaim($actor, $branch, (string) ($filters['selected'] ?? '')),
                'panelCounts' => $base()->reorder()->selectRaw('panel_name_snapshot as panel_name, count(*) as total')->groupBy('panel_name_snapshot')->pluck('total', 'panel_name')->map(static fn ($n): int => (int) $n)->all(),
                'filters' => [
                    'tab' => $tab,
                    'range' => $range,
                    'from' => $from?->toDateString(),
                    'to' => $to?->toDateString(),
                    'panel' => (string) ($filters['panel'] ?? ''),
                    'claimNo' => (string) ($filters['claim_no'] ?? ''),
                    'amountMin' => (string) ($filters['amount_min'] ?? ''),
                    'amountMax' => (string) ($filters['amount_max'] ?? ''),
                    'invoiceNo' => (string) ($filters['invoice_no'] ?? ''),
                    'name' => (string) ($filters['name'] ?? ''),
                    'q' => (string) ($filters['q'] ?? ''),
                    'selected' => (string) ($filters['selected'] ?? ''),
                    'doctor' => (string) ($filters['doctor'] ?? ''),
                    'visitType' => (string) ($filters['visit_type'] ?? ''),
                    'visitFrom' => (string) ($filters['visit_from'] ?? ''),
                    'visitTo' => (string) ($filters['visit_to'] ?? ''),
                    'dueFrom' => (string) ($filters['due_from'] ?? ''),
                    'dueTo' => (string) ($filters['due_to'] ?? ''),
                    'diagnosis' => $actor->can('panel.claims.clinical_filters.branch') ? (string) ($filters['diagnosis'] ?? '') : '',
                    'treatment' => $actor->can('panel.claims.clinical_filters.branch') ? (string) ($filters['treatment'] ?? '') : '',
                ],
                'can' => ['clinicalFilters' => $actor->can('panel.claims.clinical_filters.branch'), 'recordRemittances' => $actor->can(PanelRemittanceService::PERMISSION)],
                'claims' => [
                    'data' => $claims->getCollection()->map(fn (PanelClaim $claim): array => [
                        'publicId' => $claim->public_id,
                        'claimNo' => (string) $claim->id,
                        'patientName' => $claim->patient_name_snapshot,
                        'visitNumber' => $claim->visit_number,
                        'invoiceNumber' => $claim->invoice_number,
                        'panelName' => $claim->panel_name_snapshot,
                        'panelId' => (int) $claim->panel_id,
                        'claimAmountSen' => $claim->claim_amount_sen,
                        'status' => self::statusLabel($claim),
                        'overdue' => in_array($claim->id, $overdueIds, true),
                        'statusKey' => $claim->status,
                        'quietDays' => $quiet[$claim->id]['days'] ?? null,
                        'followUpDue' => $quiet[$claim->id]['due'] ?? false,
                        'createdAt' => $claim->created_at?->setTimezone($branch->timezone)->format('j F Y'),
                        'updatedBy' => $latest[$claim->id]['actor'] ?? null,
                        'remarks' => $paymentRemarks[$claim->id] ?? ($latest[$claim->id]['note'] ?? null),
                        'showUrl' => route('panel-claims.show', $claim),
                    ])->all(),
                    'total' => $claims->total(),
                    'currentPage' => $claims->currentPage(),
                    'lastPage' => $claims->lastPage(),
                ],
            ];
        });
    }

    /**
     * @param  EligibleAllocationRow  $row
     * @return array<string, mixed>
     */
    private function eligibleRow(object $row, Branch $branch, CarbonImmutable $today): array
    {
        $visitAt = CarbonImmutable::parse((string) $row->registered_at, 'UTC')->setTimezone($branch->timezone);
        $due = PanelClaimDueRule::dueAt($row, $visitAt);

        return [
            'allocationId' => $row->allocation_id,
            'allocationLockVersion' => (int) $row->allocation_lock_version,
            'invoiceLockVersion' => (int) $row->invoice_lock_version,
            'patientName' => $row->patient_name,
            'visitNumber' => $row->visit_number,
            'invoiceNumber' => $row->invoice_number,
            'invoiceUrl' => route('billing.show', ['visit' => $row->visit_number]),
            'panelName' => $row->panel_name_snapshot,
            'panelCode' => (string) $row->panel_code,
            'amountSen' => (int) $row->amount_sen,
            'invoiceTotalSen' => (int) $row->invoice_total_sen,
            'visitType' => (string) $row->visit_type,
            'doctorName' => $row->doctor_name === null ? null : (string) $row->doctor_name,
            'visitDate' => $visitAt->format('j F Y'),
            'visitDateIso' => $visitAt->toDateString(),
            'dueDate' => $due->format('j F Y'),
            'overdue' => PanelClaimDueRule::isOverdue($row, $due, $today),
            'remarkNote' => (string) $row->reason,
        ];
    }

    /**
     * Approved Panel allocations without a claim yet (the "invoices" Pending and Overdue lists).
     * $state: null = both, 'pending' = not yet due, 'overdue' = past the Panel's due date.
     *
     * @param  array<string, mixed>  $filters
     */
    private function eligibleQuery(User $actor, Branch $branch, array $filters, CarbonImmutable $today, ?CarbonImmutable $from, ?CarbonImmutable $to, ?string $state): Builder
    {
        $zone = $today->getTimezone();
        $dayStart = static fn (string $key): ?string => ($filters[$key] ?? '') === '' ? null : CarbonImmutable::createFromFormat('!Y-m-d', (string) $filters[$key], $zone)->startOfDay()->utc()->toDateTimeString();
        $dayEnd = static fn (string $key): ?string => ($filters[$key] ?? '') === '' ? null : CarbonImmutable::createFromFormat('!Y-m-d', (string) $filters[$key], $zone)->endOfDay()->utc()->toDateTimeString();
        $query = app(PanelClaimEligibility::class)->query($actor->organisation_id, $branch->id)
            ->select([
                'c.public_id as allocation_id',
                'c.lock_version as allocation_lock_version',
                'i.lock_version as invoice_lock_version',
                DB::raw('kpone_panel_effective(i.id) as amount_sen'), // PCA-2: the effective Panel share.
                'c.panel_name_snapshot',
                'pn.code as panel_code',
                'c.reason',
                'pn.claim_due_days',
                'pn.claim_due_rule',
                'pn.claim_due_time',
                'pn.claim_due_offset',
                'i.invoice_number',
                DB::raw('kpone_invoice_payable(i.id) as invoice_total_sen'),
                'v.visit_number',
                'v.visit_type',
                'v.registered_at',
                'p.full_name as patient_name',
                'd.name as doctor_name',
            ]);
        if ($from !== null) {
            $query->where('v.registered_at', '>=', $from->utc()->toDateTimeString());
        }
        if ($to !== null) {
            $query->where('v.registered_at', '<=', $to->utc()->toDateTimeString());
        }
        if (($filters['panel'] ?? '') !== '') {
            $query->where('c.panel_name_snapshot', (string) $filters['panel']);
        }
        if (($filters['invoice_no'] ?? '') !== '') {
            $query->where('i.invoice_number', (string) $filters['invoice_no']);
        }
        if (($filters['name'] ?? '') !== '') {
            $query->whereRaw('lower(p.full_name) like ?', [$this->likeTerm((string) $filters['name'])]);
        }
        // One search across patient name and invoice number (claim list header search).
        if (trim((string) ($filters['q'] ?? '')) !== '') {
            $term = trim((string) $filters['q']);
            $query->where(function ($group) use ($term): void {
                $group->whereRaw('lower(p.full_name) like ?', [$this->likeTerm($term)])
                    ->orWhere('i.invoice_number', $term);
            });
        }
        if (($filters['doctor'] ?? '') !== '') {
            $query->whereRaw('lower(d.name) like ?', [$this->likeTerm((string) $filters['doctor'])]);
        }
        if (in_array($filters['visit_type'] ?? '', ['consultation', 'otc'], true)) {
            $query->where('v.visit_type', (string) $filters['visit_type']);
        }
        if (($start = $dayStart('visit_from')) !== null) {
            $query->where('v.registered_at', '>=', $start);
        }
        if (($end = $dayEnd('visit_to')) !== null) {
            $query->where('v.registered_at', '<=', $end);
        }
        if (($filters['amount_min'] ?? '') !== '') {
            $query->whereRaw('kpone_panel_effective(i.id) >= ?', [(int) round(((float) $filters['amount_min']) * 100)]);
        }
        if (($filters['amount_max'] ?? '') !== '') {
            $query->whereRaw('kpone_panel_effective(i.id) <= ?', [(int) round(((float) $filters['amount_max']) * 100)]);
        }

        $this->applyClinicalFilters($query, 'v.id', $actor, $branch, $filters);

        $dueFrom = ($filters['due_from'] ?? '') === '' ? null : CarbonImmutable::createFromFormat('!Y-m-d', (string) $filters['due_from'], $zone)->startOfDay();
        $dueTo = ($filters['due_to'] ?? '') === '' ? null : CarbonImmutable::createFromFormat('!Y-m-d', (string) $filters['due_to'], $zone)->endOfDay();
        if ($state !== null || $dueFrom !== null || $dueTo !== null) {
            // Due dates depend on each Panel's rule (days, daily, weekly or monthly), so they are
            // worked out here and the query is narrowed to the matching allocations.
            $probe = clone $query;
            $probe->columns = null;
            $ids = [];
            foreach ($probe->select(['c.id as allocation_row_id', 'v.registered_at', 'pn.claim_due_days', 'pn.claim_due_rule', 'pn.claim_due_time', 'pn.claim_due_offset'])->get() as $row) {
                $due = PanelClaimDueRule::dueAt($row, CarbonImmutable::parse((string) $row->registered_at, 'UTC')->setTimezone($zone));
                $overdue = PanelClaimDueRule::isOverdue($row, $due, $today);
                if (($state === 'overdue' && ! $overdue) || ($state === 'pending' && $overdue)
                    || ($dueFrom !== null && $due->lt($dueFrom)) || ($dueTo !== null && $due->gt($dueTo))) {
                    continue;
                }
                $ids[] = (int) $row->allocation_row_id;
            }
            $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('c.id', $ids);
        }

        return $query;
    }

    public function likeTerm(string $value): string
    {
        return '%'.mb_strtolower($this->escapeLike($value)).'%';
    }

    /**
     * Diagnosis and Treatment filters read clinical content, so they are only applied for
     * actors holding panel.claims.clinical_filters.branch (owner decision 2026-10-13). They
     * narrow the list; no diagnosis or treatment text is returned.
     *
     * @param  Builder  $subject  a query whose visit id column is $visitIdColumn
     * @param  array<string, mixed>  $filters
     */
    public function applyClinicalFilters(Builder $subject, string $visitIdColumn, User $actor, Branch $branch, array $filters): void
    {
        if (! $actor->can('panel.claims.clinical_filters.branch')) {
            return;
        }
        if (($filters['diagnosis'] ?? '') !== '') {
            $term = $this->likeTerm((string) $filters['diagnosis']);
            $subject->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('clinical_encounters as ce')
                ->join('encounter_diagnoses as ed', function ($join): void {
                    $join->on('ed.clinical_encounter_id', '=', 'ce.id')->on('ed.organisation_id', '=', 'ce.organisation_id')->on('ed.branch_id', '=', 'ce.branch_id');
                })
                ->whereColumn('ce.visit_id', $visitIdColumn)
                ->where('ce.organisation_id', $actor->organisation_id)->where('ce.branch_id', $branch->id)
                ->where(fn (Builder $any) => $any->whereRaw('lower(ed.diagnosis_text) like ?', [$term])->orWhereRaw('lower(coalesce(ed.diagnosis_code, \'\')) like ?', [$term])));
        }
        if (($filters['treatment'] ?? '') !== '') {
            $term = $this->likeTerm((string) $filters['treatment']);
            $subject->where(fn (Builder $either) => $either
                ->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('clinical_encounters as ce')
                    ->join('treatment_plans as tp', function ($join): void {
                        $join->on('tp.clinical_encounter_id', '=', 'ce.id')->on('tp.organisation_id', '=', 'ce.organisation_id')->on('tp.branch_id', '=', 'ce.branch_id');
                    })
                    ->join('treatment_plan_medicine_orders as mo', function ($join): void {
                        $join->on('mo.treatment_plan_id', '=', 'tp.id')->on('mo.organisation_id', '=', 'tp.organisation_id')->on('mo.branch_id', '=', 'tp.branch_id');
                    })
                    ->whereColumn('ce.visit_id', $visitIdColumn)
                    ->where('ce.organisation_id', $actor->organisation_id)->where('ce.branch_id', $branch->id)
                    ->where('mo.status', 'active')
                    ->whereRaw('lower(mo.medicine_name_snapshot) like ?', [$term]))
                ->orWhereExists(fn (Builder $q) => $q->selectRaw('1')->from('clinical_encounters as ce')
                    ->join('treatment_plans as tp', function ($join): void {
                        $join->on('tp.clinical_encounter_id', '=', 'ce.id')->on('tp.organisation_id', '=', 'ce.organisation_id')->on('tp.branch_id', '=', 'ce.branch_id');
                    })
                    ->join('treatment_plan_service_orders as so', function ($join): void {
                        $join->on('so.treatment_plan_id', '=', 'tp.id')->on('so.organisation_id', '=', 'tp.organisation_id')->on('so.branch_id', '=', 'tp.branch_id');
                    })
                    ->whereColumn('ce.visit_id', $visitIdColumn)
                    ->where('ce.organisation_id', $actor->organisation_id)->where('ce.branch_id', $branch->id)
                    ->where('so.status', 'active')
                    ->whereRaw('lower(so.service_name_snapshot) like ?', [$term])));
        }
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null, 2: string}
     */
    private function dateWindow(array $filters, CarbonImmutable $today): array
    {
        $range = (string) ($filters['range'] ?? 'all');
        $week = $today->startOfWeek(CarbonImmutable::SUNDAY);

        return match ($range) {
            'yesterday' => [$today->subDay()->startOfDay(), $today->subDay()->endOfDay(), $range],
            'last_7_days' => [$today->subDays(6)->startOfDay(), $today->endOfDay(), $range],
            'last_30_days' => [$today->subDays(29)->startOfDay(), $today->endOfDay(), $range],
            'last_90_days' => [$today->subDays(89)->startOfDay(), $today->endOfDay(), $range],
            'this_week' => [$week, $week->addDays(6)->endOfDay(), $range],
            'this_month' => [$today->startOfMonth(), $today->endOfMonth(), $range],
            'this_year' => [$today->startOfYear(), $today->endOfYear(), $range],
            'last_week' => [$week->subWeek(), $week->subDay()->endOfDay(), $range],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth(), $range],
            'custom' => [
                isset($filters['from']) ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $filters['from'], $today->getTimezone())->startOfDay() : null,
                isset($filters['to']) ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $filters['to'], $today->getTimezone())->endOfDay() : null,
                $range,
            ],
            default => [null, null, 'all'],
        };
    }

    /** @return \Illuminate\Database\Eloquent\Builder<PanelClaim> */
    private function claimBase(User $actor, Branch $branch, ?CarbonImmutable $from, ?CarbonImmutable $to)
    {
        $query = PanelClaim::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id);
        if ($from !== null) {
            $query->where('created_at', '>=', $from->utc());
        }
        if ($to !== null) {
            $query->where('created_at', '<=', $to->utc());
        }

        return $query;
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<PanelClaim>  $query
     * @param  array<string, mixed>  $filters
     * @param  list<int>  $overdueIds
     * @return \Illuminate\Database\Eloquent\Builder<PanelClaim>
     */
    private function applyListFilters($query, array $filters, string $tab, array $overdueIds = [])
    {
        match ($tab) {
            'overdue' => $query->whereIn('id', $overdueIds),
            'todo' => $query->whereIn('status', ['prepared', 'queried']),
            'waiting' => $query->where('status', 'submitted'),
            'to_be_paid' => $query->whereIn('status', self::APPROVED),
            'done' => $query->whereIn('status', ['paid', 'rejected', 'cancelled']),
            'submitted' => $query->whereIn('status', self::SUBMITTED),
            'approved' => $query->whereIn('status', self::APPROVED),
            'rejected' => $query->where('status', 'rejected'),
            'received' => $query->where('status', 'paid'),
            default => null,
        };
        if (($filters['panel'] ?? '') !== '') {
            $query->where('panel_name_snapshot', (string) $filters['panel']);
        }
        if (($filters['claim_no'] ?? '') !== '') {
            $query->where('id', (int) $filters['claim_no']);
        }
        if (($filters['invoice_no'] ?? '') !== '') {
            $query->where('invoice_number', (string) $filters['invoice_no']);
        }
        if (($filters['name'] ?? '') !== '') {
            $query->whereRaw('lower(patient_name_snapshot) like ?', [$this->likeTerm((string) $filters['name'])]);
        }
        // One search across patient name, invoice number and claim number (claim list header search).
        if (trim((string) ($filters['q'] ?? '')) !== '') {
            $term = trim((string) $filters['q']);
            $query->where(function ($group) use ($term): void {
                $group->whereRaw('lower(patient_name_snapshot) like ?', [$this->likeTerm($term)])
                    ->orWhere('invoice_number', $term);
                if (preg_match('/^\d{1,12}$/', $term) === 1) {
                    $group->orWhere('id', (int) $term);
                }
            });
        }
        if (($filters['amount_min'] ?? '') !== '') {
            $query->where('claim_amount_sen', '>=', (int) round(((float) $filters['amount_min']) * 100));
        }
        if (($filters['amount_max'] ?? '') !== '') {
            $query->where('claim_amount_sen', '<=', (int) round(((float) $filters['amount_max']) * 100));
        }

        return $query;
    }

    /**
     * @param  callable(): \Illuminate\Database\Eloquent\Builder<PanelClaim>  $base
     * @param  callable(?string): Builder  $invoices
     * @param  list<int>  $overdueIds
     * @return array<string, array{count: int, amountSen: int}>
     */
    private function summary(callable $base, callable $invoices, array $overdueIds): array
    {
        $paid = '(select coalesce(sum(p.amount_sen), 0) from panel_claim_payments p where p.panel_claim_id = panel_claims.id and '.PanelClaimPaymentReversal::NOT_REVERSED_P.')';
        $approved = $base()->whereIn('status', self::APPROVED);
        $received = $base()->where('status', 'paid');
        $rejected = $base()->where('status', 'rejected');
        $outstanding = $base()->whereIn('status', self::APPROVED)->whereRaw("coalesce(accepted_amount_sen, 0) - {$paid} > 0");
        $figure = static fn (Builder $query): array => ['count' => (clone $query)->count(), 'amountSen' => (int) (clone $query)->sum(DB::raw('kpone_panel_effective(i.id)'))];

        return [
            'pending' => $figure($invoices(null)),
            'overdue' => ['count' => count($overdueIds), 'amountSen' => $overdueIds === [] ? 0 : (int) $base()->whereIn('id', $overdueIds)->sum('claim_amount_sen')],
            'approved' => ['count' => (clone $approved)->count(), 'amountSen' => (int) (clone $approved)->sum('accepted_amount_sen')],
            'received' => ['count' => (clone $received)->count(), 'amountSen' => (int) (clone $received)->sum('accepted_amount_sen')],
            'rejected' => ['count' => (clone $rejected)->count(), 'amountSen' => (int) (clone $rejected)->sum('claim_amount_sen')],
            'outstanding' => ['count' => (clone $outstanding)->count(), 'amountSen' => (int) (clone $outstanding)->selectRaw("coalesce(sum(coalesce(accepted_amount_sen, 0) - {$paid}), 0) as total")->value('total')],
        ];
    }

    /**
     * PNL-28a: Prepared claims that were never submitted and are past their Panel's due date. The due date uses the
     * Panel's rule (days, daily, weekly or monthly) from the visit, as the Pending list always has.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<PanelClaim>  $base
     * @return list<int>
     */
    private function overdueClaimIds($base, Branch $branch, CarbonImmutable $today): array
    {
        $ids = [];
        $rows = DB::table('panel_claims as c')
            ->join('invoices as i', 'i.id', '=', 'c.invoice_id')
            ->join('visits as v', 'v.id', '=', 'i.visit_id')
            ->join('panels as pn', function ($join): void {
                $join->on('pn.id', '=', 'c.panel_id')->on('pn.organisation_id', '=', 'c.organisation_id');
            })
            ->whereIn('c.id', (clone $base)->where('status', 'prepared')->select('id'))
            ->whereNotExists(fn (Builder $e) => $e->selectRaw('1')->from('panel_claim_events as ev')->whereColumn('ev.panel_claim_id', 'c.id')->where('ev.event_type', 'submitted'))
            ->get(['c.id', 'v.registered_at', 'pn.claim_due_days', 'pn.claim_due_rule', 'pn.claim_due_time', 'pn.claim_due_offset']);
        foreach ($rows as $row) {
            $due = PanelClaimDueRule::dueAt($row, CarbonImmutable::parse((string) $row->registered_at, 'UTC')->setTimezone($branch->timezone));
            if (PanelClaimDueRule::isOverdue($row, $due, $today)) {
                $ids[] = (int) $row->id;
            }
        }

        return $ids;
    }

    /**
     * Tab counts follow every filter except the tab itself.
     *
     * @param  callable(): \Illuminate\Database\Eloquent\Builder<PanelClaim>  $base
     * @param  callable(?string): Builder  $invoices
     * @param  array<string, mixed>  $filters
     * @param  list<int>  $overdueIds
     * @return array<string, int>
     */
    private function tabCounts(callable $base, callable $invoices, array $filters, array $overdueIds): array
    {
        $counts = [];
        foreach (self::TABS as $tab) {
            $counts[$tab] = in_array($tab, self::INVOICE_TABS, true)
                ? $invoices(null)->count()
                : $this->applyListFilters($base(), $filters, $tab, $overdueIds)->count();
        }

        return $counts;
    }

    /**
     * The Remarks column on claims shows the Panel payment reference once a remittance exists.
     *
     * @param  list<int>  $claimIds
     * @return array<int, string>
     */
    private function latestPaymentReferences(array $claimIds, User $actor, Branch $branch): array
    {
        if ($claimIds === []) {
            return [];
        }
        $remarks = [];
        $rows = DB::table('panel_claim_payments')
            ->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->whereIn('panel_claim_id', $claimIds)->whereNotNull('reference')
            ->whereRaw(PanelClaimPaymentReversal::NOT_REVERSED)
            ->orderBy('received_at')->orderBy('id')
            ->get(['panel_claim_id', 'reference']);
        foreach ($rows as $row) {
            $remarks[(int) $row->panel_claim_id] = (string) $row->reference;
        }

        return $remarks;
    }

    /**
     * @param  list<int>  $claimIds
     * @return array<int, array{actor: string|null, note: string|null}>
     */
    private function latestEvents(array $claimIds, User $actor, Branch $branch): array
    {
        if ($claimIds === []) {
            return [];
        }
        $rows = DB::table('panel_claim_events')
            ->where('panel_claim_events.organisation_id', $actor->organisation_id)
            ->where('panel_claim_events.branch_id', $branch->id)
            ->whereIn('panel_claim_events.panel_claim_id', $claimIds)
            ->orderBy('panel_claim_events.occurred_at')->orderBy('panel_claim_events.id')
            ->get(['panel_claim_events.panel_claim_id', 'panel_claim_events.event_type', 'panel_claim_events.note', 'panel_claim_events.occurred_at', 'panel_claim_events.actor_user_id']);
        $names = $this->staffNames($actor, $rows->pluck('actor_user_id')->all());
        $latest = [];
        foreach ($rows as $row) {
            $id = (int) $row->panel_claim_id;
            $latest[$id] ??= ['actor' => null, 'note' => null];
            $latest[$id]['actor'] = $names[(int) $row->actor_user_id] ?? 'Staff member';
            if ($row->note !== null && $row->note !== PanelClaimService::AUTO_NOTE) {
                $latest[$id]['note'] = (string) $row->note;
            }
        }

        return $latest;
    }

    /** @return array<string, mixed> */
    public function createDetails(User $actor, CoverageAllocation $routeAllocation): array
    {
        return DB::transaction(function () use ($actor, $routeAllocation): array {
            [$actor, $branch] = $this->context($actor);
            $allocation = CoverageAllocation::query()->whereKey($routeAllocation->id)
                ->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->firstOrFail();
            $invoice = Invoice::query()->whereKey($allocation->invoice_id)
                ->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->firstOrFail();
            $visit = Visit::query()->whereKey($invoice->visit_id)
                ->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->firstOrFail();
            abort_unless($allocation->status === 'approved' && (int) $allocation->current_invoice_guard === $invoice->id
                && $invoice->status === 'finalized' && ! $invoice->correction_hold && ! $invoice->source_stale
                && PanelShare::effective($allocation) > 0, 422);
            // PNL-15: compare with the payable total after any invoice discount or surcharge, as creation does.
            $payableSen = app(FinancialLedger::class)->chargedBeforeCredits($invoice);
            $shareSen = PanelShare::effective($allocation); // PCA-2: the effective Panel share.
            abort_unless($shareSen <= $payableSen, 422);
            $existing = PanelClaim::query()->where('coverage_allocation_id', $allocation->id)->where('claim_kind', 'original')->first();
            $patient = DB::table('patients')->where('id', $invoice->patient_id)
                ->where('organisation_id', $actor->organisation_id)->first(['full_name']);
            abort_unless($patient !== null, 422);

            // Read-only: the Panel's own claim due rule, in words, and the date it falls due for this visit (Create claim page).
            $dueRow = DB::table('panels')->where('id', $allocation->panel_id)->where('organisation_id', $actor->organisation_id)
                ->first(['claim_due_days', 'claim_due_rule', 'claim_due_time', 'claim_due_offset']);
            $visitLocal = $visit->registered_at->setTimezone($branch->timezone);

            return [
                'existingClaimUrl' => $existing === null ? null : route('panel-claims.show', $existing),
                'branch' => ['id' => $branch->id, 'today' => now()->setTimezone($branch->timezone)->toDateString()],
                'allocation' => [
                    'publicId' => $allocation->public_id, 'lockVersion' => $allocation->lock_version,
                    'invoiceLockVersion' => $invoice->lock_version, 'panelName' => $allocation->panel_name_snapshot,
                    'amountSen' => $shareSen, 'patientName' => $patient->full_name,
                    'invoiceNumber' => $invoice->invoice_number, 'invoiceTotalSen' => $payableSen, 'invoiceBreakdown' => InvoiceAdjustmentService::summary($invoice),
                    'visitDate' => $visit->registered_at->setTimezone($branch->timezone)->toDateString(),
                    'visitDateTime' => $visit->registered_at->setTimezone($branch->timezone)->format('j M Y, g:i A'),
                    'dueRule' => $dueRow === null ? null : PanelClaimDueRule::describe($dueRow),
                    'dueBy' => $dueRow === null ? null : PanelClaimDueRule::dueAt($dueRow, CarbonImmutable::instance($visitLocal))->format('j M Y'),
                    'lines' => InvoiceLine::query()->where('invoice_id', $invoice->id)->orderBy('id')->get()
                        ->map(static fn (InvoiceLine $line): array => [
                            'id' => $line->id, 'name' => $line->display_name, 'quantity' => (string) $line->quantity,
                            'unitPriceSen' => $line->unit_price_sen, 'totalSen' => $line->line_total_sen,
                        ])->all(),
                ],
            ];
        });
    }

    /**
     * A short read of one claim for the list's detail panel. It uses the same organisation and branch scope as the
     * list, shows only saved claim evidence, and carries no patient identity fields (those stay on the claim page,
     * behind panel.claims.patient_identity.view.branch and its view audit).
     *
     * @return array<string, mixed>|null
     */
    private function selectedClaim(User $actor, Branch $branch, string $publicId): ?array
    {
        if ($publicId === '') {
            return null;
        }
        $claim = PanelClaim::query()->where('public_id', $publicId)
            ->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->with(['lines', 'documents'])->first();
        if ($claim === null) {
            return null;
        }
        $events = DB::table('panel_claim_events')
            ->where('panel_claim_id', $claim->id)->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(5)
            ->get(['event_type', 'amount_sen', 'note', 'occurred_at', 'actor_user_id']);
        $actorNames = $this->staffNames($actor, $events->pluck('actor_user_id')->all());

        return [
            'publicId' => $claim->public_id,
            'claimNo' => (string) $claim->id,
            'invoiceNumber' => (string) $claim->invoice_number,
            'panelName' => (string) $claim->panel_name_snapshot,
            'memberReference' => $claim->member_reference,
            'status' => self::statusLabel($claim),
            'showUrl' => route('panel-claims.show', $claim),
            'invoiceTotalSen' => (int) $claim->invoice_total_sen,
            'claimAmountSen' => (int) $claim->claim_amount_sen,
            // The part of the invoice the Panel does not pay (never below zero).
            'notClaimedSen' => max(0, (int) $claim->invoice_total_sen - (int) $claim->claim_amount_sen),
            'lines' => $claim->lines->map(static fn ($line): array => [
                'number' => $line->line_number, 'name' => $line->display_name,
                'quantity' => (string) $line->quantity, 'totalSen' => $line->line_total_sen,
            ])->all(),
            'documents' => $claim->documents->map(static fn ($document): array => [
                'publicId' => $document->public_id, 'name' => $document->original_name,
                'url' => route('panel-claims.documents.show', [$claim, $document]),
            ])->all(),
            'events' => $events->map(fn (object $event): array => [
                'type' => (string) $event->event_type,
                'amountSen' => $event->amount_sen === null ? null : (int) $event->amount_sen,
                'note' => $event->note === null || $event->note === PanelClaimService::AUTO_NOTE ? null : (string) $event->note,
                'occurredAt' => CarbonImmutable::parse((string) $event->occurred_at)->setTimezone($branch->timezone)->format('j M Y, g:i A'),
                'actor' => $actorNames[(int) $event->actor_user_id] ?? 'Staff member',
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function show(User $actor, PanelClaim $routeClaim): array
    {
        return DB::transaction(function () use ($actor, $routeClaim): array {
            [$actor, $branch] = $this->context($actor);
            $claim = PanelClaim::query()->whereKey($routeClaim->id)
                ->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                ->with(['lines', 'payments', 'documents', 'paymentReversals'])->firstOrFail();
            $reversals = $claim->paymentReversals->keyBy('panel_claim_payment_id');
            $paid = (int) $claim->payments->reject(fn ($payment): bool => $reversals->has($payment->id))->sum('amount_sen');
            $amounts = PanelClaimAmounts::summary($claim, $paid);
            // Only saved claim evidence: never reconstruct older claims from the live Invoice.
            $originalSubtotal = (int) $claim->lines->sum('line_total_sen');
            $latestVersion = PanelClaimSnapshot::query()->where('panel_claim_id', $claim->id)->orderByDesc('version')->first(['invoice_total_sen', 'panel_adjustment_sen']);
            $currentInvoiceTotal = (int) ($latestVersion->invoice_total_sen ?? $claim->invoice_total_sen);
            $panelAdjustment = (int) ($latestVersion->panel_adjustment_sen ?? 0);
            // PNL-MED-4: the Panel's own code for each medicine line, from its list in force on the visit date.
            $panelCodes = app(PanelMedicineCodes::class)->forClaim($claim, $claim->lines);
            $lineRows = $claim->lines->map(static fn ($line): array => [
                'number' => $line->line_number,
                'type' => $line->line_type,
                'name' => $line->display_name,
                'code' => $line->code_snapshot,
                'panelCode' => $panelCodes[(int) $line->line_number] ?? null,
                'unit' => $line->unit_snapshot,
                'quantity' => (string) $line->quantity,
                'unitPriceSen' => $line->unit_price_sen,
                'totalSen' => $line->line_total_sen,
                'adjustment' => false,
            ])->all();
            $eventRows = DB::table('panel_claim_events')
                ->where('panel_claim_events.panel_claim_id', $claim->id)
                ->where('panel_claim_events.organisation_id', $actor->organisation_id)
                ->where('panel_claim_events.branch_id', $branch->id)
                ->orderBy('panel_claim_events.occurred_at')->orderBy('panel_claim_events.id')
                ->get([
                    'panel_claim_events.event_type',
                    'panel_claim_events.previous_amount_sen',
                    'panel_claim_events.amount_sen',
                    'panel_claim_events.external_reference',
                    'panel_claim_events.note',
                    'panel_claim_events.occurred_at',
                    'panel_claim_events.actor_user_id',
                ]);
            $actorNames = $this->staffNames($actor, $eventRows->pluck('actor_user_id')->all());
            $approverId = (int) DB::table('coverage_allocations')->where('id', $claim->coverage_allocation_id)->value('approved_by_user_id');
            $approverName = $this->staffNames($actor, [$approverId])[$approverId] ?? 'Staff member';
            $events = $eventRows->map(fn (object $event): array => [
                // PNL-28a: a claim made by the system step reads as such, naming whoever approved the Panel bill.
                'auto' => $event->note === PanelClaimService::AUTO_NOTE,
                'approvedBy' => $event->note === PanelClaimService::AUTO_NOTE ? $approverName : null,
                'type' => (string) $event->event_type,
                'previousAmountSen' => $event->previous_amount_sen === null ? null : (int) $event->previous_amount_sen,
                'amountSen' => $event->amount_sen === null ? null : (int) $event->amount_sen,
                'externalReference' => $event->external_reference === null ? null : (string) $event->external_reference,
                'note' => $event->note === null || $event->note === PanelClaimService::AUTO_NOTE ? null : (string) $event->note,
                'occurredAt' => CarbonImmutable::parse((string) $event->occurred_at)->setTimezone($branch->timezone)->format('j M Y, g:i A'),
                'actor' => $actorNames[(int) $event->actor_user_id] ?? 'Staff member',
            ])->all();
            $payments = $claim->payments->map(fn ($payment): array => [
                'amountSen' => $payment->amount_sen,
                'reference' => $payment->reference,
                'receivedAt' => $payment->received_at->setTimezone($branch->timezone)->format('j M Y'),
                'reversed' => $reversals->has($payment->id),
                'reversedOn' => $reversals->get($payment->id)?->reversed_at->setTimezone($branch->timezone)->format('j M Y'),
            ])->all();

            $panel = DB::table('panels')->where('id', $claim->panel_id)->where('organisation_id', $actor->organisation_id)->first(['claim_due_days', 'claim_due_rule', 'claim_due_time', 'claim_due_offset', 'verification_url']);
            $canSeeIdentity = $actor->can('panel.claims.patient_identity.view.branch');
            $patientRow = DB::table('patients')->where('id', $claim->patient_id)->where('organisation_id', $actor->organisation_id)->first(['mobile_phone']);
            $identifier = $canSeeIdentity
                ? DB::table('patient_identifiers')->where('patient_id', $claim->patient_id)->where('organisation_id', $actor->organisation_id)
                    ->whereNull('retired_at')->orderByDesc('id')->first(['identifier_type', 'normalized_value'])
                : null;
            if ($canSeeIdentity) {
                $this->audit->record('panel_claim.identity_viewed', $claim, ['record_version' => $claim->lock_version], $actor, $branch);
            }
            $submittedEvent = collect($events)->firstWhere('type', 'submitted');
            $lastEvent = collect($events)->last();
            $lastPayment = $claim->payments->reject(fn ($payment): bool => $reversals->has($payment->id))->last();
            $statusKey = $claim->status;
            $payoutBase = $claim->accepted_amount_sen ?? $claim->claim_amount_sen;
            $documents = $claim->documents->map(fn ($document): array => [
                'publicId' => $document->public_id,
                'name' => $document->original_name,
                'mimeType' => $document->mime_type,
                'sizeBytes' => $document->size_bytes,
                'uploadedAt' => $document->created_at?->setTimezone($branch->timezone)->format('j M Y, g:i A'),
                'url' => route('panel-claims.documents.show', [$claim, $document]),
            ])->all();

            $messageBody = (string) DB::table('panel_claim_message_templates')->where('organisation_id', $actor->organisation_id)
                ->where('kind', PanelClaimMessageService::KIND)->value('body');
            $message = PanelClaimMessageService::render($messageBody, [
                'panel_name' => (string) $claim->panel_name_snapshot,
                'patient_name' => (string) $claim->patient_name_snapshot,
                'patient_nric' => $identifier === null ? '(not available)' : (string) $identifier->normalized_value,
                'staff_id' => (string) ($claim->member_reference ?? 'N/A'),
                'claim_number' => (string) $claim->id,
                'claimed_amount' => 'RM '.number_format($claim->claim_amount_sen / 100, 2),
                'submission_date' => is_array($submittedEvent) ? trim(explode(',', (string) $submittedEvent['occurredAt'])[0]) : 'not yet submitted',
                'claim_link' => route('panel-claims.show', $claim),
                'clinic_name' => (string) $claim->branch_name_snapshot,
            ]);

            return [
                'branch' => ['id' => $branch->id, 'name' => $branch->name, 'today' => now()->setTimezone($branch->timezone)->toDateString()],
                'claim' => [
                    'message' => $message,
                    'publicId' => $claim->public_id,
                    'claimNo' => (string) $claim->id,
                    'lockVersion' => $claim->lock_version,
                    'status' => self::statusLabel($claim),
                    'statusKey' => $statusKey,
                    'remarks' => $claim->remarks,
                    'submittedOn' => is_array($submittedEvent) ? $submittedEvent['occurredAt'] : null,
                    'updatedBy' => is_array($lastEvent) ? $lastEvent['actor'] : null,
                    'shareUrl' => route('panel-claims.show', $claim),
                    'invoiceUrl' => route('billing.show', ['visit' => $claim->visit_number]),
                    'dueRule' => PanelClaimDueRule::describe($panel ?? (object) []),
                    'verificationUrl' => $panel?->verification_url,
                    'receivedOn' => $lastPayment?->received_at->setTimezone($branch->timezone)->format('j F Y'),
                    // PCA-2: a cancelled supplementary claim is counted in no total, so nothing is due on it.
                    'amountDueSen' => $claim->status === 'cancelled' ? 0 : max(0, $payoutBase - $paid),
                    'identityVisible' => $canSeeIdentity,
                    'canWhatsapp' => $canSeeIdentity && WhatsAppNumber::normalize($patientRow?->mobile_phone) !== null,
                    'patientPhone' => $canSeeIdentity ? $patientRow?->mobile_phone : null,
                    'patientIdentifierType' => $identifier === null ? null : strtoupper((string) $identifier->identifier_type),
                    'patientIdentifier' => $identifier === null ? null : (string) $identifier->normalized_value,
                    'documents' => $documents,
                    'canEditRemarks' => in_array($claim->status, ['prepared', 'submitted', 'queried', 'rejected'], true),
                    'patientName' => $claim->patient_name_snapshot,
                    'memberReference' => $claim->member_reference,
                    'panelName' => $claim->panel_name_snapshot,
                    'branchName' => $claim->branch_name_snapshot,
                    'visitNumber' => $claim->visit_number,
                    'visitDate' => $claim->visit_date->format('j M Y'),
                    'invoiceNumber' => $claim->invoice_number,
                    // PCA-2: the latest recorded claim version holds the invoice payable after confirmed Panel
                    // adjustments, so a plus is never mistaken for a claim-only amount above the invoice.
                    'invoiceTotalSen' => $currentInvoiceTotal,
                    'invoiceSubtotalSen' => $originalSubtotal,
                    'invoiceAdjustmentSen' => $currentInvoiceTotal - $panelAdjustment - $originalSubtotal,
                    'panelAdjustmentSen' => $panelAdjustment,
                    'claimOnlyAdjustmentSen' => max(0, $claim->claim_amount_sen - $currentInvoiceTotal),
                    'claimAmountSen' => $claim->claim_amount_sen,
                    'adjustmentSen' => max(0, $claim->claim_amount_sen - $currentInvoiceTotal),
                    'acceptedAmountSen' => $claim->accepted_amount_sen,
                    'paidAmountSen' => $paid,
                    'outstandingSen' => $amounts['outstanding'],
                    'lines' => $lineRows,
                    'events' => $events,
                    'payments' => $payments,
                    'createdAt' => $claim->created_at?->setTimezone($branch->timezone)->format('j M Y, g:i A'),
                    'canEditAmount' => in_array($claim->status, ['prepared', 'submitted', 'queried', 'rejected'], true) && $paid === 0,
                    'canSubmit' => in_array($claim->status, ['prepared', 'queried', 'rejected'], true) && $paid === 0,
                    'canRecordQuery' => $claim->status === 'submitted' && $paid === 0,
                    'canRecordDecision' => in_array($claim->status, ['submitted', 'queried'], true) && $paid === 0,
                    'canRecordPayment' => in_array($claim->status, ['accepted', 'partially_accepted', 'partially_paid'], true)
                        && $claim->accepted_amount_sen !== null && $paid < $claim->accepted_amount_sen,
                    // PCA-2: the claim's kind, links and recorded pack versions.
                    'adjustmentClaim' => PanelAdjustmentView::forClaim($claim, $branch),
                ],
                // PCA-2: the Panel share (original + adjustments) beside what is claimed, and the adjustment actions.
                // PCA-2 (Daniel): invoice-level figures and requests belong to the Billing page and the original claim. A
                // supplementary claim's page shows only that claim (adjustmentClaim), never the invoice's waiting request.
                'panelAdjustment' => $claim->claim_kind === 'supplementary' ? null
                    : PanelAdjustmentView::forInvoice($actor, Invoice::query()->findOrFail($claim->invoice_id), $branch, 'claim'),
            ];
        });
    }

    /**
     * PNL-6c: staff names follow the staff-directory visibility rule (owner BIL-2 decision); a name the viewer may
     * not see reads "Staff member".
     *
     * @param  array<int, mixed>  $userIds
     * @return array<int, string>
     */
    private function staffNames(User $viewer, array $userIds): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($userIds, static fn (mixed $id): bool => $id !== null))));
        if ($ids === []) {
            return [];
        }

        return $this->staff->visibleUsers($viewer)->whereIn('id', $ids)->pluck('name', 'id')
            ->map(static fn (mixed $name): string => (string) $name)->all();
    }

    /** Branch-scope check for claim attachments, without recording an identity view. */
    public function assertVisible(User $actor, PanelClaim $claim): void
    {
        [$actor, $branch] = $this->context($actor);
        abort_unless(PanelClaim::query()->whereKey($claim->id)->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->exists(), 404);
    }

    /** @return array{User, Branch} */
    private function context(User $actor): array
    {
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);
        $actor = $this->authority->lock($actor, $branch, 'panel.claims.manage.branch');

        return [$actor, $branch];
    }

    public static function statusLabel(PanelClaim $claim): string
    {
        return match ($claim->status) {
            'prepared' => 'Prepared',
            'submitted' => 'Submitted',
            'queried' => 'Panel query',
            'accepted' => 'Accepted',
            'partially_accepted' => 'Partially accepted',
            'rejected' => 'Rejected',
            'partially_paid' => 'Partially paid',
            'paid' => 'Paid',
            'cancelled' => 'Cancelled', // PCA-2: a supplementary claim fully covered by a later minus adjustment.
            default => 'Unknown',
        };
    }
}
