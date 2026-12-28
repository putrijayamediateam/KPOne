<?php

namespace App\Domain\Shared\Services;

use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Models\PanelClaimPaymentReversal;
use App\Domain\Visit\Billing\Models\PaymentMethod;
use App\Domain\Visit\Billing\Services\PostedReceiptProjection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type InsightPeriod array{branch: Branch, start: CarbonImmutable, end: CarbonImmutable, previousStart: CarbonImmutable, previousEnd: CarbonImmutable}
 * @phpstan-type InsightPeriods array<int, InsightPeriod>
 * @phpstan-type VisitSample array{id: int, branch_id: int, registered_at: string, completed_at: string|null, status: string, priority: string, queued_at: string|null, called_at: string|null, encounter_id: int|null, checked_out_at: string|null}
 */
class ClinicInsightsReportService
{
    private const MAX_RANGE_DAYS = 366;

    public function __construct(private InsightsBranchScope $scope) {}

    /** @return list<array{code: string, name: string}> */
    public function branches(User $actor): array
    {
        return array_values(Branch::query()
            ->with('organisation:id,name')
            ->where('organisation_id', $actor->organisation_id)
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(static fn (Branch $branch): array => [
                'code' => $branch->code,
                'name' => $branch->organisation->name.' '.$branch->name,
            ])->all());
    }

    /**
     * The doctor filter's choices. With a branch (INS-BM-3, for a branch-only person) it lists only doctors with an
     * assignment at that branch in effect today, or who were the assigned or attending doctor on a visit there in the
     * last year, so a locum or covering doctor stays selectable.
     *
     * @return list<array{id: int, name: string, branch: string}>
     */
    public function doctors(User $actor, ?Branch $branch = null): array
    {
        $today = $branch ? CarbonImmutable::now($branch->timezone)->toDateString() : null;
        $since = CarbonImmutable::now('UTC')->subDays(self::MAX_RANGE_DAYS);

        return array_values(DB::table('users')
            ->join('model_has_roles', function ($join): void {
                $join->on('model_has_roles.model_id', '=', 'users.id')
                    ->where('model_has_roles.model_type', User::class);
            })
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->leftJoin('staff_profiles', 'staff_profiles.user_id', '=', 'users.id')
            ->leftJoin('staff_branch_assignments as assignments', function ($join): void {
                $join->on('assignments.staff_profile_id', '=', 'staff_profiles.id')
                    ->where('assignments.is_primary', true);
            })
            ->leftJoin('branches', 'branches.id', '=', 'assignments.branch_id')
            ->where('users.organisation_id', $actor->organisation_id)
            ->where('users.is_active', true)
            ->where('roles.name', 'resident_doctor')
            ->when($branch !== null, fn ($query) => $query->where(function ($related) use ($branch, $today, $since): void {
                $related->whereExists(fn ($assigned) => $assigned->selectRaw('1')->from('staff_branch_assignments as here')
                    ->join('staff_profiles as profile', 'profile.id', '=', 'here.staff_profile_id')
                    ->whereColumn('profile.user_id', 'users.id')
                    ->where('here.branch_id', $branch->id)
                    ->whereDate('here.valid_from', '<=', $today)
                    ->where(fn ($open) => $open->whereNull('here.valid_until')->orWhereDate('here.valid_until', '>=', $today)))
                    ->orWhereExists(fn ($visit) => $visit->selectRaw('1')->from('visits')
                        ->whereColumn('visits.assigned_doctor_user_id', 'users.id')
                        ->where('visits.branch_id', $branch->id)
                        ->where('visits.registered_at', '>=', $since))
                    ->orWhereExists(fn ($checkout) => $checkout->selectRaw('1')->from('consultation_checkouts')
                        ->whereColumn('consultation_checkouts.attending_doctor_user_id', 'users.id')
                        ->where('consultation_checkouts.branch_id', $branch->id)
                        ->where('consultation_checkouts.created_at', '>=', $since));
            }))
            ->selectRaw('users.id, users.name, branches.name as branch_name')
            ->distinct()
            ->orderBy('users.name')
            ->get()
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'branch' => (string) ($row->branch_name ?? ''),
            ])->all());
    }

    /** @return array<string, mixed> */
    public function report(
        User $actor,
        string $section,
        string $branchCode,
        string $from,
        string $to,
        ?int $doctorId,
    ): array {
        // INS-BM-7: the service's own branch guard (a branch-only person: one assigned branch, never "all").
        $this->scope->enforceServiceScope($actor, $branchCode);
        $branches = Branch::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        if ($branchCode !== 'all') {
            $branches = $branches->where('code', $branchCode)->values();
            abort_if($branches->isEmpty(), 404);
        }
        if ($doctorId !== null) {
            abort_unless(DB::table('users')
                ->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('users.id', $doctorId)
                ->where('users.organisation_id', $actor->organisation_id)
                ->where('users.is_active', true)
                ->where('model_has_roles.model_type', User::class)
                ->where('roles.name', 'resident_doctor')
                ->exists(), 404);
        }

        $fromDate = CarbonImmutable::createFromFormat('!Y-m-d', $from);
        $toDate = CarbonImmutable::createFromFormat('!Y-m-d', $to);
        abort_if($fromDate === null || $toDate === null || $toDate->lt($fromDate), 422);
        abort_if($fromDate->diffInDays($toDate) >= self::MAX_RANGE_DAYS, 422, 'Insights date ranges cannot exceed one year.');

        $previousTo = $fromDate->subDay();
        $previousFrom = $previousTo->subDays($fromDate->diffInDays($toDate));
        $periods = $this->periods($branches, $fromDate, $toDate);
        $previousPeriods = $this->periods($branches, $previousFrom, $previousTo);

        $payload = match ($section) {
            'sales' => $this->sales($actor, $periods, $previousPeriods, $doctorId),
            'in-clinic' => $this->inClinic($actor, $periods, $previousPeriods, $doctorId),
            'payments' => $this->payments($actor, $periods, $doctorId),
            'inventory' => $this->inventory($actor, $branches, $periods),
            'patients' => $this->patients($actor, $periods, $fromDate, $toDate, $doctorId),
            default => abort(404),
        };

        return [
            'section' => $section,
            'branch' => $branchCode,
            'from' => $fromDate->toDateString(),
            'to' => $toDate->toDateString(),
            'previousFrom' => $previousFrom->toDateString(),
            'previousTo' => $previousTo->toDateString(),
            'doctor' => $doctorId,
            'report' => $payload,
        ];
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @return InsightPeriods
     */
    private function periods(Collection $branches, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $branches->mapWithKeys(static function (Branch $branch) use ($from, $to): array {
            $start = $from->setTimezone($branch->timezone)->startOfDay()->utc();
            $end = $to->setTimezone($branch->timezone)->addDay()->startOfDay()->utc();
            $days = $from->diffInDays($to) + 1;

            return [$branch->id => [
                'branch' => $branch,
                'start' => $start,
                'end' => $end,
                'previousStart' => $start->subDays($days),
                'previousEnd' => $start,
            ]];
        })->all();
    }

    /**
     * @param  InsightPeriods  $periods
     */
    private function scopePeriod(Builder $query, array $periods, string $dateColumn, string $branchColumn): void
    {
        InvoiceSalesProjection::scopePeriods($query, $periods, $dateColumn, $branchColumn); // BIL-30: one shared scope.
    }

    /**
     * PCA-3: confirmed Panel claim adjustments by confirmation time (signed), in the same branch periods and doctor
     * filter as invoices.
     *
     * @param  InsightPeriods  $periods
     */
    private function panelAdjustmentQuery(User $actor, array $periods, ?int $doctorId): Builder
    {
        $query = InvoiceSalesProjection::confirmedPanelAdjustments($actor->organisation_id);
        $this->scopePeriod($query, $periods, 'confirmed_at', 'branch_id');
        if ($doctorId !== null) {
            $query->whereIn('consultation_checkout_id', DB::table('consultation_checkouts')->where('attending_doctor_user_id', $doctorId)->select('id'));
        }

        return $query;
    }

    /**
     * PCA-3: refund credits and Panel claim adjustments as one credit-shaped table (amount taken off, by its own day),
     * for the daily trend and the provider rows.
     *
     * @param  InsightPeriods  $periods
     */
    private function offsetQuery(User $actor, array $periods, ?int $doctorId): Builder
    {
        $query = InvoiceSalesProjection::netOffsets($actor->organisation_id);
        $this->scopePeriod($query, $periods, 'decided_at', 'branch_id');
        if ($doctorId !== null) {
            $query->whereIn('consultation_checkout_id', DB::table('consultation_checkouts')->where('attending_doctor_user_id', $doctorId)->select('id'));
        }

        return $query;
    }

    /**
     * @param  InsightPeriods  $periods
     */
    private function invoiceQuery(User $actor, array $periods, ?int $doctorId = null): Builder
    {
        return InvoiceSalesProjection::invoices($actor->organisation_id, $periods, $doctorId); // BIL-30: shared cohort.
    }

    /**
     * @param  InsightPeriods  $periods
     * @param  InsightPeriods  $previous
     * @return array<string, mixed>
     */
    private function sales(User $actor, array $periods, array $previous, ?int $doctorId): array
    {
        $current = $this->invoiceQuery($actor, $periods, $doctorId);
        $prior = $this->invoiceQuery($actor, $previous, $doctorId);
        // BIL-10: refund credits come off net sales on the day the refund was approved. PCA-3: confirmed Panel claim
        // adjustments count on the day they were confirmed, so past days never change. BIL-30: one shared sum, so
        // sales targets read the same figure.
        $net = InvoiceSalesProjection::netSales($actor->organisation_id, $periods, $doctorId);
        $creditSen = $net['refundCreditsSen'];
        $adjustmentSen = $net['panelAdjustmentsSen'];
        $offsets = $this->offsetQuery($actor, $periods, $doctorId);
        $invoiceTotal = $net['invoiceSen'];
        $total = $net['netSen'];
        $patientCount = (int) (clone $current)->distinct()->count('invoices.patient_id');
        $previousTotal = InvoiceSalesProjection::netSales($actor->organisation_id, $previous, $doctorId)['netSen'];
        $previousPatients = (int) (clone $prior)->distinct()->count('invoices.patient_id');

        $returning = DB::table('invoices')
            ->where('invoices.organisation_id', $actor->organisation_id)
            ->where('invoices.status', 'finalized');
        $this->scopePeriod($returning, $periods, 'invoices.finalized_at', 'invoices.branch_id');
        if ($doctorId !== null) {
            $returning->whereExists(fn (Builder $checkout) => $checkout->selectRaw('1')->from('consultation_checkouts')
                ->whereColumn('consultation_checkouts.id', 'invoices.consultation_checkout_id')
                ->where('consultation_checkouts.attending_doctor_user_id', $doctorId));
        }
        $priorVisit = DB::table('visits as previous')
            ->selectRaw('1')
            ->whereColumn('previous.patient_id', 'invoices.patient_id')
            ->whereColumn('previous.id', '<>', 'invoices.visit_id')
            ->where('previous.organisation_id', $actor->organisation_id)
            ->where('previous.status', 'completed')
            ->whereColumn('previous.completed_at', '<', 'invoices.finalized_at');
        $returningTotal = (int) (clone $returning)->whereExists($priorVisit)->sum(DB::raw(InvoiceSalesProjection::PAYABLE));
        $newTotal = $invoiceTotal - $returningTotal; // New and returning are invoice sales; refund credits are their own row.

        $rows = (clone $current)->selectRaw('invoices.branch_id, invoices.finalized_at, invoices.patient_id, kpone_invoice_payable(invoices.id) AS total_sen')->get();
        $days = [];
        $dailyPatients = [];
        foreach ($rows as $row) {
            $branch = $periods[$row->branch_id]['branch'];
            $key = CarbonImmutable::parse($row->finalized_at, 'UTC')->setTimezone($branch->timezone)->toDateString();
            $days[$key] = ($days[$key] ?? 0) + (int) $row->total_sen;
            $dailyPatients[$key][$row->patient_id] = true;
        }
        foreach ((clone $offsets)->get(['branch_id', 'decided_at', 'amount_sen']) as $credit) {
            $key = CarbonImmutable::parse($credit->decided_at, 'UTC')->setTimezone($periods[$credit->branch_id]['branch']->timezone)->toDateString();
            $days[$key] = ($days[$key] ?? 0) - (int) $credit->amount_sen;
        }

        $loadRankings = function (array $lineTypes) use ($actor, $periods, $doctorId): Collection {
            $query = DB::table('invoice_lines as lines')
                ->join('invoices', 'invoices.id', '=', 'lines.invoice_id')
                ->where('invoices.organisation_id', $actor->organisation_id)
                ->where('invoices.status', 'finalized')
                ->whereIn('lines.line_type', $lineTypes);
            $this->scopePeriod($query, $periods, 'invoices.finalized_at', 'invoices.branch_id');
            if ($doctorId !== null) {
                $query->whereExists(fn (Builder $checkout) => $checkout->selectRaw('1')->from('consultation_checkouts')
                    ->whereColumn('consultation_checkouts.id', 'invoices.consultation_checkout_id')
                    ->where('consultation_checkouts.attending_doctor_user_id', $doctorId));
            }

            return $query
                ->selectRaw('lines.line_type, lines.display_name as name, SUM(coalesce(lines.package_share_sen, lines.line_total_sen)) as sales_sen, SUM(lines.quantity) as units_sold, COUNT(DISTINCT invoices.patient_id) as patients')
                ->groupBy('lines.line_type', 'lines.display_name')
                ->orderByDesc('sales_sen')
                ->limit(101)
                ->get();
        };
        $serviceRows = $loadRankings(['consultation', 'service']);
        $medicineRows = $loadRankings(['medicine']);
        $mapRanking = static fn (object $row): array => [
            'name' => (string) data_get($row, 'name'),
            'salesSen' => (int) data_get($row, 'sales_sen'),
            'unitsSold' => (float) data_get($row, 'units_sold'),
            'patients' => (int) data_get($row, 'patients'),
        ];
        $limitRankingRows = fn (Collection $rows): array => [
            'rows' => $rows->take(100)->map($mapRanking)->values()->all(),
            'truncated' => $rows->count() > 100,
        ];
        $services = $limitRankingRows($serviceRows);
        $medicines = $limitRankingRows($medicineRows);
        // The package line at its price. Its items are also in the rows above, at their share of that price (PKG-4c).
        $packages = $limitRankingRows($loadRankings(['package']));

        $providersQuery = DB::table('invoices')
            ->join('consultation_checkouts', 'consultation_checkouts.id', '=', 'invoices.consultation_checkout_id')
            ->join('users', 'users.id', '=', 'consultation_checkouts.attending_doctor_user_id')
            ->where('invoices.organisation_id', $actor->organisation_id)
            ->where('invoices.status', 'finalized');
        $this->scopePeriod($providersQuery, $periods, 'invoices.finalized_at', 'invoices.branch_id');
        if ($doctorId !== null) {
            $providersQuery->where('users.id', $doctorId);
        }
        $providers = $providersQuery
            ->selectRaw('users.id, users.name, SUM(kpone_invoice_payable(invoices.id)) as sales_sen, COUNT(DISTINCT invoices.patient_id) as patients')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('sales_sen')
            ->limit(101)
            ->get()
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'salesSen' => (int) $row->sales_sen,
                'patients' => (int) $row->patients,
            ]);
        $providersTruncated = $providers->count() > 100;
        $providers = $providers->take(100)->values()->all();
        $otc = null;
        if ($doctorId === null) {
            $otcQuery = DB::table('invoices')->where('invoices.organisation_id', $actor->organisation_id)->where('invoices.status', 'finalized');
            $this->scopePeriod($otcQuery, $periods, 'invoices.finalized_at', 'invoices.branch_id');
            $otc = OtcProviderRow::from($otcQuery);
        }
        // BIL-12: refund credits come off their invoice's doctor (or the OTC row) on the approval day.
        // PCA-3: Panel claim adjustments are added to the same rows on their confirmation day.
        $withCredits = InvoiceSalesProjection::withCredits($actor->organisation_id, $providers, $offsets, $otc, $doctorId === null, $providersTruncated);
        $providers = $withCredits['otc'] === null ? $withCredits['doctors'] : [...$withCredits['doctors'], $withCredits['otc']];

        return [
            'kind' => 'sales',
            'summary' => [
                'totalSen' => $total,
                'reconciliation' => InvoiceSalesProjection::reconciliation($current, $creditSen, $adjustmentSen),
                'newSen' => $newTotal,
                'returningSen' => $returningTotal,
                'patients' => $patientCount,
                'perPatientSen' => $patientCount === 0 ? 0 : (int) round($total / $patientCount),
                'previousTotalSen' => $previousTotal,
                'previousPatients' => $previousPatients,
                'previousPerPatientSen' => $previousPatients === 0 ? 0 : (int) round($previousTotal / $previousPatients),
            ],
            'dailyTrend' => collect($days)->sortKeys()->map(static fn (int $value, string $date): array => ['date' => $date, 'salesSen' => $value, 'patients' => count($dailyPatients[$date] ?? [])])->values()->all(),
            'services' => $services['rows'],
            'medicines' => $medicines['rows'],
            'rankingTruncated' => [
                'services' => $services['truncated'],
                'medicines' => $medicines['truncated'],
                'packages' => $packages['truncated'],
                'providers' => $providersTruncated,
            ],
            'packages' => $packages['rows'],
            'providers' => $providers,
        ];
    }

    /**
     * @param  InsightPeriods  $periods
     * @param  InsightPeriods  $previous
     * @return array<string, mixed>
     */
    private function inClinic(User $actor, array $periods, array $previous, ?int $doctorId): array
    {
        $currentVisits = $this->visitRows($actor, $periods, $doctorId);
        $previousVisits = $this->visitRows($actor, $previous, $doctorId);
        $now = CarbonImmutable::now('UTC');
        $currentTime = $this->visitTimeSummary($currentVisits, $periods, $now);
        $previousTime = $this->visitTimeSummary($previousVisits, $previous, $now);
        $daily = [];
        $hourly = array_fill(0, 24, 0);
        $priority = ['urgent' => 0, 'normal' => 0];
        $occupancy = [];
        foreach ($currentVisits as $visit) {
            $registered = CarbonImmutable::parse($visit['registered_at'], 'UTC')->setTimezone($periods[$visit['branch_id']]['branch']->timezone);
            $daily[$registered->toDateString()] = ($daily[$registered->toDateString()] ?? 0) + 1;
            $hourly[$registered->hour]++;
            $priority[$visit['priority'] === 'urgent' ? 'urgent' : 'normal']++;
            $weekday = (int) $registered->dayOfWeek;
            $occupancy[$weekday][$registered->hour] = ($occupancy[$weekday][$registered->hour] ?? 0) + 1;
        }

        return [
            'kind' => 'in-clinic',
            'time' => [
                'inClinic' => $this->compareTime($currentTime['inClinic'], $previousTime['inClinic']),
                'waiting' => $this->compareTime($currentTime['waiting'], $previousTime['waiting']),
                'serving' => $this->compareTime($currentTime['serving'], $previousTime['serving']),
            ],
            'dailyVisits' => collect($daily)->sortKeys()->map(static fn (int $count, string $date): array => ['date' => $date, 'patients' => $count])->values()->all(),
            'hourlyPatients' => array_map(static fn (int $hour, int $count): array => ['hour' => $hour, 'patients' => $count], array_keys($hourly), array_values($hourly)),
            'priority' => $priority,
            'doctorOccupancy' => $occupancy,
        ];
    }

    /**
     * @param  InsightPeriods  $periods
     * @return iterable<VisitSample>
     */
    private function visitRows(User $actor, array $periods, ?int $doctorId): iterable
    {
        $query = DB::table('visits')
            ->leftJoin('queue_entries', 'queue_entries.visit_id', '=', 'visits.id')
            ->leftJoin('consultation_checkouts', 'consultation_checkouts.visit_id', '=', 'visits.id')
            ->leftJoin('clinical_encounters', 'clinical_encounters.visit_id', '=', 'visits.id')
            ->where('visits.organisation_id', $actor->organisation_id)
            ->whereIn('visits.status', ['registered', 'completed']);
        $this->scopePeriod($query, $periods, 'visits.registered_at', 'visits.branch_id');
        if ($doctorId !== null) {
            $query->where('visits.assigned_doctor_user_id', $doctorId);
        }

        return $query->selectRaw('visits.id, visits.branch_id, visits.registered_at, visits.completed_at, visits.status, visits.priority, queue_entries.queued_at, queue_entries.called_at, clinical_encounters.id as encounter_id, MAX(consultation_checkouts.checked_out_at) as checked_out_at')
            ->groupBy('visits.id', 'visits.branch_id', 'visits.registered_at', 'visits.completed_at', 'visits.status', 'visits.priority', 'queue_entries.queued_at', 'queue_entries.called_at', 'clinical_encounters.id')
            ->get()
            ->map(static fn (object $row): array => [
                'id' => (int) data_get($row, 'id'),
                'branch_id' => (int) data_get($row, 'branch_id'),
                'registered_at' => (string) data_get($row, 'registered_at'),
                'completed_at' => data_get($row, 'completed_at') === null ? null : (string) data_get($row, 'completed_at'),
                'status' => (string) data_get($row, 'status'),
                'priority' => (string) data_get($row, 'priority'),
                'queued_at' => data_get($row, 'queued_at') === null ? null : (string) data_get($row, 'queued_at'),
                'called_at' => data_get($row, 'called_at') === null ? null : (string) data_get($row, 'called_at'),
                'encounter_id' => data_get($row, 'encounter_id') === null ? null : (int) data_get($row, 'encounter_id'),
                'checked_out_at' => data_get($row, 'checked_out_at') === null ? null : (string) data_get($row, 'checked_out_at'),
            ]);
    }

    /**
     * @param  iterable<VisitSample>  $visits
     * @param  InsightPeriods  $periods
     * @return array<string, array{average: int, longest: int, longestAt: string|null, trend: list<array{date: string, minutes: int}>}>
     */
    private function visitTimeSummary(iterable $visits, array $periods, CarbonImmutable $now): array
    {
        $visits = collect($visits);
        $values = ['inClinic' => [], 'waiting' => [], 'serving' => []];
        $encounterIds = $visits->pluck('encounter_id')->filter()->unique()->values();
        $holds = $encounterIds->isEmpty()
            ? collect()
            : DB::table('consultation_holds')
                ->whereIn('clinical_encounter_id', $encounterIds)
                ->get(['clinical_encounter_id', 'held_at', 'resumed_at'])
                ->groupBy('clinical_encounter_id');
        foreach ($visits as $visit) {
            $registered = CarbonImmutable::parse($visit['registered_at'], 'UTC');
            $completed = $visit['completed_at'] === null ? null : CarbonImmutable::parse($visit['completed_at'], 'UTC');
            $queued = $visit['queued_at'] === null ? null : CarbonImmutable::parse($visit['queued_at'], 'UTC');
            $called = $visit['called_at'] === null ? null : CarbonImmutable::parse($visit['called_at'], 'UTC');
            $checkout = $visit['checked_out_at'] === null ? null : CarbonImmutable::parse($visit['checked_out_at'], 'UTC');
            $timezone = $periods[$visit['branch_id']]['branch']->timezone;
            $registeredLocal = $registered->setTimezone($timezone);
            $registeredDate = $registeredLocal->toDateString();
            $isOngoingToday = $visit['status'] === 'registered'
                && $registeredDate === $now->setTimezone($timezone)->toDateString();
            $inClinicEnd = $completed ?? ($isOngoingToday ? $now : null);
            if ($inClinicEnd !== null) {
                $values['inClinic'][] = ['minutes' => $this->minutes($registered, $inClinicEnd), 'date' => $registeredDate];
            }
            $waitingEnd = $called ?? ($isOngoingToday && $queued !== null ? $now : null);
            if ($queued !== null && $waitingEnd !== null) {
                $values['waiting'][] = ['minutes' => $this->minutes($queued, $waitingEnd), 'date' => $registeredDate];
            }
            $servingEnd = $checkout ?? ($isOngoingToday && $called !== null ? $now : null);
            if ($called !== null && $servingEnd !== null) {
                $servingMinutes = $this->minutes($called, $servingEnd);
                foreach ($holds->get($visit['encounter_id'], collect()) as $hold) {
                    $heldAt = CarbonImmutable::parse((string) data_get($hold, 'held_at'), 'UTC');
                    $resumedAt = data_get($hold, 'resumed_at') === null
                        ? ($isOngoingToday ? $now : null)
                        : CarbonImmutable::parse((string) data_get($hold, 'resumed_at'), 'UTC');
                    if ($resumedAt === null) {
                        continue;
                    }
                    $servingMinutes = max(
                        0,
                        $servingMinutes - $this->minutes($heldAt, $resumedAt),
                    );
                }
                $values['serving'][] = ['minutes' => $servingMinutes, 'date' => $registeredDate];
            }
        }

        return array_map(static function (array $samples): array {
            $minutes = array_column($samples, 'minutes');
            $longest = $samples === [] ? null : collect($samples)->sortByDesc('minutes')->first();
            $byDate = [];
            foreach ($samples as $sample) {
                $byDate[$sample['date']][] = $sample['minutes'];
            }

            return [
                'average' => $minutes === [] ? 0 : (int) round(array_sum($minutes) / count($minutes)),
                'longest' => $minutes === [] ? 0 : max($minutes),
                'longestAt' => $longest['date'] ?? null,
                'trend' => array_values(collect($byDate)->sortKeys()->map(static fn (array $values, string $date): array => [
                    'date' => $date,
                    'minutes' => (int) round(array_sum($values) / count($values)),
                ])->all()),
            ];
        }, $values);
    }

    /**
     * @param  array{average: int, longest: int, longestAt: string|null, trend: list<array{date: string, minutes: int}>}  $current
     * @param  array{average: int, longest: int, longestAt: string|null, trend: list<array{date: string, minutes: int}>}  $previous
     * @return array{average: int, longest: int, longestAt: string|null, trend: list<array{date: string, minutes: int}>, previousAverage: int, previousLongest: int, previousLongestAt: string|null, previousTrend: list<array{date: string, minutes: int}>}
     */
    private function compareTime(array $current, array $previous): array
    {
        return [
            ...$current,
            'previousAverage' => $previous['average'],
            'previousLongest' => $previous['longest'],
            'previousLongestAt' => $previous['longestAt'],
            'previousTrend' => $previous['trend'],
        ];
    }

    private function minutes(CarbonImmutable $start, CarbonImmutable $end): int
    {
        return max(0, (int) round(($end->getTimestamp() - $start->getTimestamp()) / 60));
    }

    /**
     * Original receipts and reversals are both attributed to received_at, not reversal time.
     * Net is exactly the current posted-receipt cohort used in terminal reconciliation.
     *
     * @param  InsightPeriods  $periods
     * @param  list<string>  $visitTypes
     * @return list<array{date:string, methodCode:string, method:string, receiptsSen:int, reversedSen:int, netSen:int}>
     */
    private function dailyReceipts(User $actor, array $periods, ?int $doctorId, array $visitTypes = []): array
    {
        $days = [];
        $methods = [];
        $dates = [];
        $codes = PaymentMethod::query()->where('organisation_id', $actor->organisation_id)->pluck('code', 'id');
        foreach ($periods as $period) {
            $branch = $period['branch'];
            for ($date = $period['start']->setTimezone($branch->timezone)->startOfDay(); $date->utc()->lt($period['end']); $date = $date->addDay()) {
                $dates[$date->toDateString()] = true;
            }
            $query = PostedReceiptProjection::query($actor->organisation_id, $branch->id, $period['start'], $period['end'], ['posted', 'reversed']);
            if ($doctorId !== null) {
                $query->whereExists(fn (Builder $allocation) => $allocation->selectRaw('1')->from('payment_allocations')
                    ->join('invoices', 'invoices.id', '=', 'payment_allocations.invoice_id')
                    ->join('consultation_checkouts', 'consultation_checkouts.id', '=', 'invoices.consultation_checkout_id')
                    ->whereColumn('payment_allocations.payment_id', 'payments.id')
                    ->where('invoices.organisation_id', $actor->organisation_id)
                    ->where('consultation_checkouts.attending_doctor_user_id', $doctorId));
            }
            PostedReceiptProjection::filterVisitTypes($query, $actor->organisation_id, $visitTypes);
            foreach ($query->get(['received_at', 'method_snapshot', 'payment_method_id', 'amount_sen', 'status']) as $payment) {
                $date = $payment->received_at->setTimezone($branch->timezone)->toDateString();
                $method = (string) $codes[$payment->payment_method_id];
                $methods[$method][$payment->method_snapshot] = true;
                $amounts = PostedReceiptProjection::amounts($payment->amount_sen, $payment->status);
                $days[$date][$method]['receipts'] = ($days[$date][$method]['receipts'] ?? 0) + $amounts['receiptsSen'];
                $days[$date][$method]['reversed'] = ($days[$date][$method]['reversed'] ?? 0) + $amounts['reversedSen'];
            }
        }
        // No receipt methods in this range: still represent every empty date explicitly.
        if ($methods === []) {
            $methods['(none)']['(none)'] = true;
        }
        ksort($dates);
        ksort($methods);
        $rows = [];
        foreach (array_keys($dates) as $date) {
            foreach (array_keys($methods) as $method) {
                $gross = $days[$date][$method]['receipts'] ?? 0;
                $reversed = $days[$date][$method]['reversed'] ?? 0;
                $names = array_keys($methods[$method]);
                sort($names);
                $rows[] = ['date' => $date, 'methodCode' => (string) $method, 'method' => implode(' / ', $names), 'receiptsSen' => $gross, 'reversedSen' => $reversed, 'netSen' => $gross - $reversed];
            }
        }

        return $rows;
    }

    /** @param list<string> $visitTypes
     * @return list<array{date:string,methodCode:string,method:string,receiptsSen:int,reversedSen:int,netSen:int}>
     */
    public function branchReceiptRows(User $actor, Branch $branch, string $from, string $to, array $visitTypes = []): array
    {
        $this->scope->enforceServiceScope($actor, $branch->code);

        return $this->dailyReceipts($actor, $this->periods(collect([$branch]), CarbonImmutable::parse($from, 'UTC'), CarbonImmutable::parse($to, 'UTC')), null, $visitTypes);
    }

    /**
     * @param  InsightPeriods  $periods
     * @return array<string, mixed>
     */
    private function payments(User $actor, array $periods, ?int $doctorId): array
    {
        $invoices = $this->invoiceQuery($actor, $periods, $doctorId);
        $selfPay = (int) (clone $invoices)->whereExists(fn (Builder $visit) => $visit->selectRaw('1')->from('visits')
            ->whereColumn('visits.id', 'invoices.visit_id')->where('visits.coverage_type', 'self_pay'))->sum(DB::raw(InvoiceSalesProjection::PAYABLE));
        $panelSales = (int) (clone $invoices)->whereExists(fn (Builder $visit) => $visit->selectRaw('1')->from('visits')
            ->whereColumn('visits.id', 'invoices.visit_id')->where('visits.coverage_type', 'panel'))->sum(DB::raw(InvoiceSalesProjection::PAYABLE));
        // PCA-3: confirmed Panel claim adjustments count as Panel sales on the day they were confirmed.
        $panelAdjustments = $this->panelAdjustmentQuery($actor, $periods, $doctorId);
        $panelSales += (int) (clone $panelAdjustments)->sum('amount_sen');
        $adjustmentByPanel = (clone $panelAdjustments)->selectRaw('panel_name, SUM(amount_sen) AS amount')->groupBy('panel_name')->pluck('amount', 'panel_name');
        $paid = DB::table('payments')
            ->join('payment_allocations', 'payment_allocations.payment_id', '=', 'payments.id')
            ->join('invoices', 'invoices.id', '=', 'payment_allocations.invoice_id')
            ->where('payments.organisation_id', $actor->organisation_id)
            ->where('payments.status', 'posted')
            ->where('invoices.status', 'finalized');
        $this->scopePeriod($paid, $periods, 'payments.received_at', 'payments.branch_id');
        if ($doctorId !== null) {
            $paid->whereExists(fn (Builder $checkout) => $checkout->selectRaw('1')->from('consultation_checkouts')
                ->whereColumn('consultation_checkouts.id', 'invoices.consultation_checkout_id')
                ->where('consultation_checkouts.attending_doctor_user_id', $doctorId));
        }
        $methodRows = (clone $paid)->join('payment_methods', 'payment_methods.id', '=', 'payments.payment_method_id')
            ->selectRaw('payments.method_snapshot as name, SUM(payment_allocations.amount_sen) as amount_sen')
            ->groupBy('payments.method_snapshot')
            ->orderByDesc('amount_sen')
            ->get()
            ->map(static fn (object $row): array => ['name' => (string) $row->name, 'amountSen' => (int) $row->amount_sen])
            ->all();
        $received = (int) (clone $paid)->sum('payment_allocations.amount_sen');
        $outstanding = DB::table('invoices')
            ->where('invoices.organisation_id', $actor->organisation_id)
            ->where('invoices.status', 'finalized');
        $this->scopePeriod($outstanding, $periods, 'invoices.finalized_at', 'invoices.branch_id');
        if ($doctorId !== null) {
            $outstanding->whereExists(fn (Builder $checkout) => $checkout->selectRaw('1')->from('consultation_checkouts')
                ->whereColumn('consultation_checkouts.id', 'invoices.consultation_checkout_id')
                ->where('consultation_checkouts.attending_doctor_user_id', $doctorId));
        }
        $dueExpression = <<<'SQL'
            kpone_invoice_payable(invoices.id)
            - COALESCE((SELECT SUM(ca.amount_sen) FROM coverage_allocations ca WHERE ca.invoice_id = invoices.id AND ca.status = 'approved'), 0)
            - COALESCE((SELECT SUM(pa.amount_sen) FROM payment_allocations pa JOIN payments p ON p.id = pa.payment_id WHERE pa.invoice_id = invoices.id AND p.status = 'posted'), 0)
        SQL;
        $outstandingTotal = (int) ((clone $outstanding)->selectRaw("SUM({$dueExpression}) as due_sen")->value('due_sen') ?? 0);
        $outstandingCount = (clone $outstanding)->whereRaw("({$dueExpression}) > 0")->count();
        $panelRows = DB::table('coverage_allocations')
            ->join('invoices', 'invoices.id', '=', 'coverage_allocations.invoice_id')
            ->where('coverage_allocations.organisation_id', $actor->organisation_id)
            ->where('invoices.status', 'finalized');
        $this->scopePeriod($panelRows, $periods, 'invoices.finalized_at', 'coverage_allocations.branch_id');
        if ($doctorId !== null) {
            $panelRows->whereExists(fn (Builder $checkout) => $checkout->selectRaw('1')->from('consultation_checkouts')
                ->whereColumn('consultation_checkouts.id', 'invoices.consultation_checkout_id')
                ->where('consultation_checkouts.attending_doctor_user_id', $doctorId));
        }
        // PNL-6: reversed Panel payments are left out, so a correction changes the period of the original payment.
        $claimPaymentTotals = DB::table('panel_claim_payments')
            ->whereRaw(PanelClaimPaymentReversal::NOT_REVERSED)
            ->select('panel_claim_id')
            ->selectRaw('SUM(amount_sen) as amount_sen')
            ->groupBy('panel_claim_id');
        $claimCohort = DB::table('panel_claims')
            ->join('invoices', 'invoices.id', '=', 'panel_claims.invoice_id')
            ->leftJoinSub($claimPaymentTotals, 'claim_payment_totals', 'claim_payment_totals.panel_claim_id', '=', 'panel_claims.id')
            ->where('panel_claims.organisation_id', $actor->organisation_id)
            ->whereColumn('invoices.organisation_id', 'panel_claims.organisation_id')
            ->whereColumn('invoices.branch_id', 'panel_claims.branch_id')
            ->where('invoices.status', 'finalized');
        $this->scopePeriod($claimCohort, $periods, 'invoices.finalized_at', 'panel_claims.branch_id');
        if ($doctorId !== null) {
            $claimCohort->whereExists(fn (Builder $checkout) => $checkout->selectRaw('1')->from('consultation_checkouts')
                ->whereColumn('consultation_checkouts.id', 'invoices.consultation_checkout_id')
                ->where('consultation_checkouts.attending_doctor_user_id', $doctorId));
        }
        $claimPackAmount = (int) (clone $claimCohort)->sum('panel_claims.claim_amount_sen');
        $claimAcceptedAmount = (int) (clone $claimCohort)->sum('panel_claims.accepted_amount_sen');
        $claimOutstandingAmount = (int) ((clone $claimCohort)->selectRaw('SUM(CASE WHEN panel_claims.accepted_amount_sen > COALESCE(claim_payment_totals.amount_sen, 0) THEN panel_claims.accepted_amount_sen - COALESCE(claim_payment_totals.amount_sen, 0) ELSE 0 END) as amount_sen')->value('amount_sen') ?? 0);
        $claimRemittances = DB::table('panel_claim_payments')
            ->join('panel_claims', 'panel_claims.id', '=', 'panel_claim_payments.panel_claim_id')
            ->join('invoices', 'invoices.id', '=', 'panel_claims.invoice_id')
            ->where('panel_claim_payments.organisation_id', $actor->organisation_id)
            ->whereRaw(PanelClaimPaymentReversal::NOT_REVERSED)
            ->whereColumn('panel_claims.organisation_id', 'panel_claim_payments.organisation_id')
            ->whereColumn('panel_claims.branch_id', 'panel_claim_payments.branch_id')
            ->whereColumn('invoices.organisation_id', 'panel_claims.organisation_id')
            ->whereColumn('invoices.branch_id', 'panel_claims.branch_id')
            ->where('invoices.status', 'finalized');
        $this->scopePeriod($claimRemittances, $periods, 'panel_claim_payments.received_at', 'panel_claim_payments.branch_id');
        if ($doctorId !== null) {
            $claimRemittances->whereExists(fn (Builder $checkout) => $checkout->selectRaw('1')->from('consultation_checkouts')
                ->whereColumn('consultation_checkouts.id', 'invoices.consultation_checkout_id')
                ->where('consultation_checkouts.attending_doctor_user_id', $doctorId));
        }
        $claimRemittedAmount = (int) (clone $claimRemittances)->sum('panel_claim_payments.amount_sen');
        $remittedByPanel = DB::table('panel_claim_payments')
            ->join('panel_claims', 'panel_claims.id', '=', 'panel_claim_payments.panel_claim_id')
            ->join('invoices', 'invoices.id', '=', 'panel_claims.invoice_id')
            ->where('panel_claim_payments.organisation_id', $actor->organisation_id)
            ->whereRaw(PanelClaimPaymentReversal::NOT_REVERSED)
            ->whereColumn('panel_claims.organisation_id', 'panel_claim_payments.organisation_id')
            ->whereColumn('panel_claims.branch_id', 'panel_claim_payments.branch_id')
            ->whereColumn('invoices.organisation_id', 'panel_claims.organisation_id')
            ->whereColumn('invoices.branch_id', 'panel_claims.branch_id')
            ->where('invoices.status', 'finalized');
        $this->scopePeriod($remittedByPanel, $periods, 'panel_claim_payments.received_at', 'panel_claim_payments.branch_id');
        if ($doctorId !== null) {
            $remittedByPanel->whereExists(fn (Builder $checkout) => $checkout->selectRaw('1')->from('consultation_checkouts')
                ->whereColumn('consultation_checkouts.id', 'invoices.consultation_checkout_id')
                ->where('consultation_checkouts.attending_doctor_user_id', $doctorId));
        }
        $remittedByPanel = $remittedByPanel->selectRaw('panel_claims.panel_name_snapshot as name, SUM(panel_claim_payments.amount_sen) as amount_sen')
            ->groupBy('panel_claims.panel_name_snapshot')->pluck('amount_sen', 'name');
        $claimRanking = (clone $claimCohort)
            ->selectRaw(<<<'SQL'
                panel_claims.panel_name_snapshot as name,
                SUM(panel_claims.claim_amount_sen) as claim_amount_sen,
                SUM(COALESCE(panel_claims.accepted_amount_sen, 0)) as accepted_amount_sen,
                SUM(CASE
                    WHEN panel_claims.accepted_amount_sen > COALESCE(claim_payment_totals.amount_sen, 0)
                    THEN panel_claims.accepted_amount_sen - COALESCE(claim_payment_totals.amount_sen, 0)
                    ELSE 0
                END) as outstanding_amount_sen
            SQL)
            ->groupBy('panel_claims.panel_name_snapshot')
            ->orderByDesc('claim_amount_sen')
            ->limit(50)
            ->get()
            ->map(fn (object $row): array => [
                'name' => (string) $row->name,
                'claimAmountSen' => (int) $row->claim_amount_sen,
                'acceptedClaimSen' => (int) $row->accepted_amount_sen,
                'remittedClaimSen' => (int) ($remittedByPanel[$row->name] ?? 0),
                'outstandingClaimSen' => (int) $row->outstanding_amount_sen,
            ])->all();

        return [
            'kind' => 'payments',
            'summary' => [
                'selfPaySalesSen' => $selfPay,
                'panelSalesSen' => $panelSales,
                'receivedSen' => $received,
                'outstandingSen' => max(0, $outstandingTotal),
                'outstandingInvoices' => $outstandingCount,
                'panelClaimPacksSen' => $claimPackAmount,
                'panelClaimsAcceptedSen' => $claimAcceptedAmount,
                'panelRemittancesReceivedSen' => $claimRemittedAmount,
                'panelClaimsOutstandingSen' => $claimOutstandingAmount,
            ],
            'paymentMethods' => $methodRows,
            'dailyReceipts' => $this->dailyReceipts($actor, $periods, $doctorId),
            'panelClaims' => $claimRanking,
            'panels' => self::withPanelAdjustments($panelRows->selectRaw('coverage_allocations.panel_name_snapshot as name, SUM(coverage_allocations.amount_sen) as billed_sen, SUM(CASE WHEN coverage_allocations.status = ? THEN coverage_allocations.amount_sen ELSE 0 END) as approved_sen, SUM(CASE WHEN coverage_allocations.status = ? THEN coverage_allocations.amount_sen ELSE 0 END) as rejected_sen', ['approved', 'rejected'])
                ->groupBy('coverage_allocations.panel_name_snapshot')
                ->orderByDesc('billed_sen')
                ->limit(50)
                ->get()
                ->map(static fn (object $row): array => [
                    'name' => (string) $row->name,
                    'billedSen' => (int) $row->billed_sen,
                    'approvedSen' => (int) $row->approved_sen,
                    'rejectedSen' => (int) $row->rejected_sen,
                ])->all(), $adjustmentByPanel->all()),
        ];
    }

    /**
     * PCA-3: confirmed Panel claim adjustments are added to each Panel's billed and approved figures on the day they
     * were confirmed. A Panel with only an adjustment in the period still gets its row.
     *
     * @param  array<int, array{name: string, billedSen: int, approvedSen: int, rejectedSen: int}>  $rows
     * @param  array<string, int|string>  $adjustments  signed sum by Panel name
     * @return array<int, array{name: string, billedSen: int, approvedSen: int, rejectedSen: int}>
     */
    private static function withPanelAdjustments(array $rows, array $adjustments): array
    {
        if ($adjustments === []) {
            return $rows;
        }
        $byName = collect($rows)->keyBy('name')->all();
        foreach ($adjustments as $name => $amount) {
            $row = $byName[$name] ?? ['name' => (string) $name, 'billedSen' => 0, 'approvedSen' => 0, 'rejectedSen' => 0];
            $byName[$name] = [...$row, 'billedSen' => $row['billedSen'] + (int) $amount, 'approvedSen' => $row['approvedSen'] + (int) $amount];
        }

        return collect($byName)->sortByDesc('billedSen')->take(50)->values()->all();
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @param  InsightPeriods  $periods
     * @return array<string, mixed>
     */
    private function inventory(User $actor, Collection $branches, array $periods): array
    {
        $branchIds = $branches->pluck('id')->all();
        $balances = DB::table('inventory_stock_balances as balances')
            ->join('inventory_locations as locations', 'locations.id', '=', 'balances.inventory_location_id')
            ->join('inventory_skus as skus', 'skus.id', '=', 'balances.inventory_sku_id')
            ->join('inventory_items as items', 'items.id', '=', 'skus.inventory_item_id')
            ->leftJoin('inventory_reorder_levels as levels', function ($join): void {
                $join->on('levels.inventory_location_id', '=', 'balances.inventory_location_id')
                    ->on('levels.inventory_sku_id', '=', 'balances.inventory_sku_id');
            })
            ->where('balances.organisation_id', $actor->organisation_id)
            ->where('locations.organisation_id', $actor->organisation_id)
            ->whereIn('locations.branch_id', $branchIds)
            ->where('locations.type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)
            ->selectRaw('balances.inventory_location_id, balances.inventory_sku_id, skus.sku_code, items.generic_name, SUM(balances.quantity) as quantity, MAX(COALESCE(levels.reorder_level, 0)) as reorder_level')
            ->groupBy('balances.inventory_location_id', 'balances.inventory_sku_id', 'skus.sku_code', 'items.generic_name')
            ->get();
        $low = $balances->filter(static fn (object $row): bool => (float) $row->reorder_level > 0 && (float) $row->quantity <= (float) $row->reorder_level)->count();
        $expiryEnd = CarbonImmutable::now('UTC')->addDays(30)->toDateString();
        $expiring = DB::table('inventory_batches as batches')
            ->join('inventory_stock_balances as balances', 'balances.inventory_batch_id', '=', 'batches.id')
            ->join('inventory_locations as locations', 'locations.id', '=', 'balances.inventory_location_id')
            ->where('batches.organisation_id', $actor->organisation_id)
            ->whereIn('locations.branch_id', $branchIds)
            ->where('locations.type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)
            ->where('batches.status', 'available')
            ->where('batches.expiry_date', '>=', now()->toDateString())
            ->where('batches.expiry_date', '<=', $expiryEnd)
            ->where('balances.quantity', '>', 0)
            ->distinct('batches.id')
            ->count('batches.id');
        // STK-15c: a governed count loss whose reversal was later approved is left out, the same rule as write-offs
        // (STK-15b), whenever the reversal happened. Legacy stocktake losses have no governed case and still count.
        $stocktakeLoss = DB::table('stock_movements')
            ->join('inventory_locations as source_locations', 'source_locations.id', '=', 'stock_movements.source_location_id')
            ->where('stock_movements.organisation_id', $actor->organisation_id)
            ->where('stock_movements.movement_type', 'stocktake_loss')
            ->whereNotExists(fn (Builder $reversed) => $reversed->selectRaw('1')->from('inventory_governed_cases as counts')
                ->join('inventory_governed_cases as reversals', 'reversals.reverses_case_id', '=', 'counts.id')
                ->join('inventory_governed_actions as approvals', 'approvals.case_id', '=', 'reversals.id')
                // Deliberately inside the subquery: a legacy loss (other reference type) never matches and still counts.
                ->where('stock_movements.reference_type', 'inventory_governed_case')
                ->whereColumn('counts.public_id', 'stock_movements.reference_public_id')
                ->whereColumn('counts.organisation_id', 'stock_movements.organisation_id')
                ->where('approvals.action', 'approved'))
            ->whereIn('source_locations.branch_id', $branchIds)
            ->tap(fn (Builder $query) => $this->scopePeriod($query, $periods, 'stock_movements.occurred_at', 'source_locations.branch_id'))
            ->sum('stock_movements.quantity');
        $damageAdjustments = DB::table('stock_movements')
            ->join('inventory_locations as source_locations', 'source_locations.id', '=', 'stock_movements.source_location_id')
            ->join('inventory_adjustments as adjustments', 'adjustments.public_id', '=', 'stock_movements.reference_public_id')
            ->where('stock_movements.organisation_id', $actor->organisation_id)
            ->where('stock_movements.movement_type', 'adjustment_out')
            ->where('stock_movements.reference_type', 'inventory_adjustment')
            ->where('adjustments.reason_code', 'damage')
            ->whereIn('source_locations.branch_id', $branchIds)
            ->tap(fn (Builder $query) => $this->scopePeriod($query, $periods, 'stock_movements.occurred_at', 'source_locations.branch_id'))
            ->sum('stock_movements.quantity');
        // STK-15b: approved STK-5 governed write-offs (expired and other). A write-off whose reversal was later approved
        // is left out, whenever the reversal happened, so the figure belongs to the period of the original write-off.
        // Governed count losses already post stocktake_loss above (reversed ones left out, STK-15c), so nothing is counted twice.
        $writeOffs = DB::table('stock_movements')
            ->join('inventory_locations as source_locations', 'source_locations.id', '=', 'stock_movements.source_location_id')
            ->join('inventory_governed_cases as cases', function ($join): void {
                $join->on('cases.public_id', '=', 'stock_movements.reference_public_id')->on('cases.organisation_id', '=', 'stock_movements.organisation_id');
            })
            ->where('stock_movements.organisation_id', $actor->organisation_id)
            ->whereIn('stock_movements.movement_type', [StockMovement::TYPE_EXPIRY_WRITEOFF, StockMovement::TYPE_STOCK_WRITEOFF])
            ->where('stock_movements.reference_type', 'inventory_governed_case')
            ->where('cases.kind', 'writeoff')
            ->whereNotExists(fn (Builder $reversed) => $reversed->selectRaw('1')->from('inventory_governed_cases as reversals')
                ->join('inventory_governed_actions as approvals', 'approvals.case_id', '=', 'reversals.id')
                ->whereColumn('reversals.reverses_case_id', 'cases.id')->where('approvals.action', 'approved'))
            ->whereIn('source_locations.branch_id', $branchIds)
            ->tap(fn (Builder $query) => $this->scopePeriod($query, $periods, 'stock_movements.occurred_at', 'source_locations.branch_id'))
            ->sum('stock_movements.quantity');
        $wastage = (float) $stocktakeLoss + (float) $damageAdjustments + (float) $writeOffs;
        // STK-15: treatment-room waste (STK-8), shown on its own line. An entry a supervisor later reversed is left out,
        // whenever the reversal happened, so the figure belongs to the period of the original entry.
        $treatmentWaste = DB::table('inventory_treatment_usages as usages')
            ->leftJoin('inventory_treatment_usage_reversals as reversals', 'reversals.usage_id', '=', 'usages.id')
            ->where('usages.organisation_id', $actor->organisation_id)
            ->where('usages.kind', 'waste')
            ->whereNull('reversals.id')
            ->whereIn('usages.branch_id', $branchIds)
            ->tap(fn (Builder $query) => $this->scopePeriod($query, $periods, 'usages.created_at', 'usages.branch_id'))
            ->sum('usages.quantity');
        $medicines = DB::table('invoice_lines as lines')
            ->join('invoices', 'invoices.id', '=', 'lines.invoice_id')
            ->where('invoices.organisation_id', $actor->organisation_id)
            ->where('invoices.status', 'finalized')
            ->where('lines.line_type', 'medicine');
        $this->scopePeriod($medicines, $periods, 'invoices.finalized_at', 'invoices.branch_id');

        return [
            'kind' => 'inventory',
            'summary' => [
                'lowStockItems' => $low,
                'expiringBatchesNext30Days' => $expiring,
                'wastageUnits' => $wastage,
                'treatmentWasteUnits' => (float) $treatmentWaste,
                'inventoryValueAvailable' => false,
                'costOfInventorySoldAvailable' => false,
            ],
            'medicineSales' => $medicines->selectRaw('lines.display_name as name, SUM(coalesce(lines.package_share_sen, lines.line_total_sen)) as sales_sen, SUM(lines.quantity) as units_sold')
                ->groupBy('lines.display_name')
                ->orderByDesc('sales_sen')
                ->limit(100)
                ->get()
                ->map(static fn (object $row): array => ['name' => (string) $row->name, 'salesSen' => (int) $row->sales_sen, 'unitsSold' => (float) $row->units_sold])
                ->all(),
        ];
    }

    /**
     * @param  InsightPeriods  $periods
     * @return array<string, mixed>
     */
    private function patients(User $actor, array $periods, CarbonImmutable $from, CarbonImmutable $to, ?int $doctorId): array
    {
        $query = DB::table('visits')
            ->join('patients', 'patients.id', '=', 'visits.patient_id')
            ->where('visits.organisation_id', $actor->organisation_id)
            ->whereIn('visits.status', ['registered', 'completed']);
        $this->scopePeriod($query, $periods, 'visits.registered_at', 'visits.branch_id');
        if ($doctorId !== null) {
            $query->where('visits.assigned_doctor_user_id', $doctorId);
        }
        $patientRows = $query->selectRaw('patients.id, patients.date_of_birth, patients.sex, COUNT(visits.id) as visits')
            ->groupBy('patients.id', 'patients.date_of_birth', 'patients.sex')
            ->get();
        $ageBands = ['0-17' => 0, '18-25' => 0, '26-40' => 0, '41-59' => 0, '60+' => 0, 'Unknown' => 0];
        $sexCounts = ['male' => 0, 'female' => 0, 'other/unknown' => 0];
        // Page review (owner, 9 Dec 2026): the same patients counted by age band and sex together, for the age and
        // gender pyramid. Counts only; each row adds up to its age band and each column to its sex.
        $ageBySex = array_map(static fn (): array => $sexCounts, $ageBands);
        $visitFrequency = ['Once' => 0, 'Twice' => 0, '3 times' => 0, '4+ times' => 0];
        $referenceDate = $to->endOfDay();
        foreach ($patientRows as $row) {
            $age = $row->date_of_birth === null ? null : CarbonImmutable::parse($row->date_of_birth)->diffInYears($referenceDate);
            $band = $age === null ? 'Unknown' : match (true) {
                $age <= 17 => '0-17',
                $age <= 25 => '18-25',
                $age <= 40 => '26-40',
                $age <= 59 => '41-59',
                default => '60+',
            };
            $sex = in_array($row->sex, ['male', 'female'], true) ? $row->sex : 'other/unknown';
            $ageBands[$band]++;
            $sexCounts[$sex]++;
            $ageBySex[$band][$sex]++;
            $frequency = (int) $row->visits;
            $visitFrequency[$frequency === 1 ? 'Once' : ($frequency === 2 ? 'Twice' : ($frequency === 3 ? '3 times' : '4+ times'))]++;
        }

        return [
            'kind' => 'patients',
            'summary' => [
                'patients' => $patientRows->count(),
                'visits' => (int) $patientRows->sum('visits'),
                'appointmentsAvailable' => false,
            ],
            'age' => $ageBands,
            'gender' => $sexCounts,
            'ageByGender' => $ageBySex,
            'visitFrequency' => $visitFrequency,
            'walkInVsAppointment' => null,
        ];
    }
}
