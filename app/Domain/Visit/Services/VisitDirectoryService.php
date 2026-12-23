<?php

namespace App\Domain\Visit\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Dispensary\Services\DispensaryDirectoryService;
use App\Domain\Clinical\Models\ConsultationCheckout;
use App\Domain\Clinical\Triage\TriagePermissions;
use App\Domain\Clinical\Triage\TriageZoneProjection;
use App\Domain\Clinical\Triage\VisitTriageAssessment;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Patient\Models\Patient;
use App\Domain\Patient\Models\PublicPatientIntake;
use App\Domain\Patient\Services\PatientDirectoryService;
use App\Domain\Patient\Services\PatientIdentityService;
use App\Domain\Patient\Services\PublicIntakeReviewService;
use App\Domain\Patient\Services\VisitWhatsAppEligibility;
use App\Domain\Queue\Display\DoctorRoomService;
use App\Domain\Queue\Models\BranchRoom;
use App\Domain\Queue\Models\OtcQueueEntry;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\Policies\QueueEntryPolicy;
use App\Domain\Queue\QueueNumberFormat;
use App\Domain\Queue\Readiness\CallHoldProjection;
use App\Domain\Shared\PrintedPhone;
use App\Domain\Visit\Assignment\DoctorAssignmentService;
use App\Domain\Visit\Models\Panel;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Policies\VisitPolicy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VisitDirectoryService
{
    public function __construct(
        private BranchAccessService $branches,
        private VisitDoctorEligibilityService $doctors,
        private PatientDirectoryService $patients,
        private VisitPolicy $visitPolicy,
        private DispensaryDirectoryService $dispensary,
        private VisitReasonService $reasons,
        private VisitHistoryService $history,
        private DoctorAssignmentService $assignment,
    ) {}

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<string, mixed>
     */
    public function search(User $actor, array $criteria): array
    {
        Gate::forUser($actor)->authorize('viewAny', Visit::class);
        $dispensaryBoard = ($criteria['board_status'] ?? null) === 'dispensary'
            ? $this->dispensary->board($actor, $criteria) : null;
        $branch = $this->activeBranch($actor);
        [$from, $to] = $this->dateRange($branch, $criteria);
        $query = Visit::query()
            ->select([
                'id',
                'organisation_id',
                'branch_id',
                'patient_id',
                'visit_number',
                'visit_type',
                'priority',
                'visit_reason',
                'assigned_doctor_user_id',
                'coverage_type',
                'coverage_panel_name_snapshot', 'coverage_panel_note', 'coverage_member_reference', 'visit_note',
                'registered_at',
                'status',
                'lock_version',
                'completed_at',
            ])
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->where(function ($day) use ($branch, $criteria, $from, $to): void {
                $day->whereBetween('registered_at', [$from, $to]);
                // Owner, 21 Dec 2026: on the default "today" board, a visit from an earlier day that is still open stays
                // listed (marked Carry-over), as the Consultation queue keeps its carry-over. Bounded to 30 days back.
                // The board page loads with no dates, then sends today's date and carry_over with every search.
                $noDates = blank($criteria['date_from'] ?? null) && blank($criteria['date_to'] ?? null);
                $boardToday = filter_var($criteria['carry_over'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    && $from->eq(now()->setTimezone($branch->timezone)->startOfDay())
                    && $to->eq(now()->setTimezone($branch->timezone)->endOfDay());
                if ($noDates || $boardToday) {
                    $day->orWhere(fn ($open) => $open->where('status', Visit::STATUS_REGISTERED)
                        ->whereBetween('registered_at', [$from->copy()->subDays(30), $from]));
                }
            })
            ->with([
                'patient:id,organisation_id,patient_number,full_name,mobile_phone,date_of_birth,sex',
                'assignedDoctor:id,name',
                'reasonAssignments.reason:id,public_id,name',
                'queueEntry:id,organisation_id,branch_id,visit_id,operational_date,queue_number,status,queued_at,called_at,returned_from_dispensary_at,lock_version',
                'otcQueueEntry:id,visit_id,queue_number,status,queued_at',
                'clinicalEncounter.holds',
            ]);

        $patientQuery = trim((string) ($criteria['patient_query'] ?? ''));
        if ($patientQuery !== '') {
            $query->whereHas('patient', function ($patient) use ($patientQuery): void {
                if (preg_match('/\AKP-\d{8}\z/i', $patientQuery) === 1) {
                    $patient->where('patient_number', Str::upper($patientQuery));
                } else {
                    $patient->whereRaw("search_name LIKE ? ESCAPE '\\'", ['%'.$this->escapeLike(Str::lower($patientQuery)).'%']);
                }
            });
        }
        foreach (['visit_type', 'priority', 'coverage_type', 'status'] as $field) {
            if (filled($criteria[$field] ?? null)) {
                $query->where($field, $criteria[$field]);
            }
        }
        if (filled($criteria['doctor_id'] ?? null)) {
            $query->where('assigned_doctor_user_id', (int) $criteria['doctor_id']);
        }

        $tabCounts = $this->tabCounts($query, $actor, $branch, $criteria);
        if ($dispensaryBoard !== null) {
            return [...$dispensaryBoard, 'tabCounts' => $tabCounts];
        }
        $boardStatus = (string) ($criteria['board_status'] ?? 'all');
        if ($boardStatus === 'billing') {
            abort_unless($actor->can('billing.view.branch'), 404);
        }
        if ($boardStatus === 'triage') {
            abort_unless($actor->can(TriagePermissions::RECORD_BRANCH), 404);
        }
        $predicate = $this->tabPredicates()[$boardStatus] ?? null;
        if ($predicate !== null) {
            $query->whereRaw($predicate);
        }

        // TRI-1b: the Triage tab lists the longest-waiting patient first; every other tab stays newest first.
        $boardStatus === 'triage' ? $query->oldest('registered_at')->oldest('id') : $query->latest('registered_at');
        $paginator = $query->paginate(25, page: (int) ($criteria['page'] ?? 1), total: $tabCounts[$boardStatus] ?? $tabCounts['all']);
        $effectiveDate = now()->setTimezone($branch->timezone)->toDateString();
        $eligibleDoctorIds = $this->doctors->eligibleDoctors($branch, $effectiveDate)
            ->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        $queueHints = app(QueueEntryPolicy::class)->boardHints($actor, $branch);
        $actionHints = [];
        $visits = $paginator->getCollection();
        $checkouts = ConsultationCheckout::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->whereIn('current_visit_guard', $visits->map(fn (Visit $visit): int => $visit->id)->all())->get(['current_visit_guard', 'route', 'created_at'])->keyBy('current_visit_guard');
        $cases = DispensaryCase::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->whereIn('visit_id', $visits->map(fn (Visit $visit): int => $visit->id)->all())->orderBy('id')->get(['visit_id', 'public_id', 'case_type', 'status', 'created_at', 'updated_at'])->groupBy('visit_id');

        $readinessIds = $paginator->getCollection()->map(fn ($visit) => $this->visibleQueueEntry($actor, $visit, $queueHints)?->id)->filter()->values()->all();
        $readiness = app(CallHoldProjection::class)->rows($actor, array_values($readinessIds));
        // TRI-1c: the zone chip, only for CA, CA Supervisor and the patient's own doctor (one query).
        $triageZones = app(TriageZoneProjection::class)->forVisits($actor, $paginator->getCollection()
            ->map(fn (Visit $visit): array => TriageZoneProjection::subject($visit, $this->visibleQueueEntry($actor, $visit, $queueHints)))->all());
        // Registration board = demo, expanded row: when the latest triage was recorded, only for visits whose zone this
        // viewer may already see (the same gate as the zone chip), one query for the page.
        $triagedIds = collect($triageZones)->filter(fn (array $zone): bool => $zone['triaged'])->keys()->all();
        // Rebuild page 3: the triage recorder (CA, CA Supervisor) also sees when triage was done on visits past Waiting.
        $triageRecorder = $actor->can(TriagePermissions::RECORD_BRANCH);
        if ($triageRecorder) {
            // Waiting visits are already covered by the zone above; only add those past Waiting (no extra query when none).
            $triagedIds = array_values(array_unique([...$triagedIds, ...$paginator->getCollection()
                ->filter(fn (Visit $visit): bool => $visit->visit_type === 'consultation'
                    && ($visit->status !== Visit::STATUS_REGISTERED || ($visit->queueEntry !== null && $visit->queueEntry->status !== QueueEntry::STATUS_WAITING)))
                ->map(fn (Visit $visit): int => $visit->id)->values()->all()]));
        }
        $triageTimes = $triagedIds === [] ? collect() : VisitTriageAssessment::query()
            ->from('visit_triage_assessments as t')
            ->where('t.organisation_id', $actor->organisation_id)
            ->whereIn('t.visit_id', $triagedIds)
            ->whereRaw('t.sequence = (SELECT max(m.sequence) FROM visit_triage_assessments m WHERE m.visit_id = t.visit_id)')
            ->get(['t.visit_id', 't.recorded_at'])->keyBy('visit_id');
        foreach ($paginator->getCollection() as $visit) {
            $visit->setRelation('callReadiness', $readiness[$visit->queueEntry?->id] ?? null);
            $visit->setRelation('triageZone', $triageZones[$visit->id] ?? null);
        }

        // Registration board = demo: the doctor's room today for a waiting consultation, so the action reads "Call in to
        // Room N". It is the room Call In itself resolves (DoctorRoomService::roomFor), looked up once per distinct
        // doctor on this page, never per row. Read-only; a doctor with no room gets null and the action stays "Call In".
        $rooms = app(DoctorRoomService::class);
        $waitingDoctorIds = $paginator->getCollection()
            ->filter(fn (Visit $visit): bool => $visit->assigned_doctor_user_id !== null
                && $visit->queueEntry?->status === QueueEntry::STATUS_WAITING)
            ->pluck('assigned_doctor_user_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();
        $waitingDoctorIds = array_values($waitingDoctorIds);
        $roomNames = collect($rooms->roomsFor($waitingDoctorIds, $branch, $rooms->operationalDate($branch)))
            ->map(fn (?BranchRoom $room): ?string => $room?->name);

        return [
            'data' => $paginator->getCollection()
                ->map(function (Visit $visit) use ($actor, $branch, $eligibleDoctorIds, &$actionHints, $checkouts, $cases, $queueHints, $roomNames, $triageTimes, $triageZones, $triageRecorder): array {
                    $visit->setRelation('branch', $branch);

                    return [
                        ...$this->row($actor, $visit, $branch, $eligibleDoctorIds, $actionHints, $checkouts->get($visit->id), $cases->get($visit->id) ?? collect(), $queueHints),
                        'callRoom' => $visit->assigned_doctor_user_id !== null && $visit->queueEntry?->status === QueueEntry::STATUS_WAITING
                            ? ($roomNames[(int) $visit->assigned_doctor_user_id] ?? null) : null,
                        'details' => $this->expandedDetails($visit, $branch, $triageTimes->get($visit->id)?->recorded_at, $checkouts->get($visit->id), $cases->get($visit->id) ?? collect(), $triageRecorder || isset($triageZones[$visit->id]), Gate::forUser($actor)->allows('view', $visit->patient)),
                    ];
                })
                ->values(),
            'tabCounts' => $tabCounts,
            'total' => $paginator->total(),
            'currentPage' => $paginator->currentPage(),
            'lastPage' => $paginator->lastPage(),
        ];
    }

    /**
     * Registration board = demo, expanded row: read-only facts already on this visit's own records. The phone is masked
     * here (last four digits only), the member reference is the Panel's own text, and the timeline is built from stored
     * timestamps in the branch's time zone. The triage step appears only when the zone itself is visible to this viewer.
     *
     * Rebuild page 3 (owner, 21 Dec 2026): `journey` is the prototype's "Journey today": its fixed steps in order, each
     * with its time (or none yet) and the minutes spent there (to the next step, or to now while the visit is open).
     *
     * @param  Collection<int, DispensaryCase>  $cases
     * @return array{phone: string|null, memberReference: string|null, timeline: list<array{at: string, what: string}>, journey: list<array{what: string, at: string|null, minutes: int|null}>}
     */
    private function expandedDetails(Visit $visit, Branch $branch, mixed $triageAt, ?ConsultationCheckout $checkout = null, ?Collection $cases = null, bool $triageVisible = false, bool $showPhone = false): array
    {
        $steps = [['Registered', $visit->registered_at]];
        $entry = $visit->queueEntry;
        if ($entry instanceof QueueEntry) {
            $steps[] = ['Sent to waiting', $entry->queued_at];
        }
        if ($triageAt !== null) {
            $steps[] = ['Triaged', CarbonImmutable::parse($triageAt)];
        }
        if ($entry instanceof QueueEntry && $entry->called_at !== null) {
            $steps[] = ['Called in', $entry->called_at];
        }
        if ($visit->completed_at !== null) {
            $steps[] = ['Completed', $visit->completed_at];
        }
        $steps = collect($steps)
            ->sortBy(fn (array $step) => CarbonImmutable::parse($step[1])->getTimestamp())->values();

        return [
            // Rebuild page 3 (owner, 22 Dec 2026): the whole number, as the prototype shows, for anyone who may open the
            // patient's record (where the number is shown anyway); masked for everyone else.
            'phone' => $showPhone ? PrintedPhone::format($visit->patient->mobile_phone) : app(PatientIdentityService::class)->maskPhone($visit->patient->mobile_phone),
            'memberReference' => $visit->coverage_type === 'panel' ? $visit->coverage_member_reference : null,
            'timeline' => array_values($steps->map(fn (array $step): array => [
                'at' => CarbonImmutable::parse($step[1])->setTimezone($branch->timezone)->format('H:i'),
                'what' => $step[0],
            ])->all()),
            'journey' => $this->journey($visit, $branch, $triageAt, $checkout, $cases ?? collect(), $triageVisible),
        ];
    }

    /**
     * @param  Collection<int, DispensaryCase>  $cases
     * @return list<array{what: string, at: string|null, minutes: int|null}>
     */
    private function journey(Visit $visit, Branch $branch, mixed $triageAt, ?ConsultationCheckout $checkout, Collection $cases, bool $triageVisible): array
    {
        $completedCase = $cases->where('status', DispensaryCase::STATUS_COMPLETED)->max('updated_at');
        $steps = array_filter([
            ['Registered', $visit->registered_at],
            // The triage step shows only where this viewer may see the zone (the same gate as the zone chip).
            $triageVisible && ($triageAt !== null || $visit->visit_type !== 'otc') ? ['Triage done', $triageAt] : null,
            $visit->visit_type !== 'otc' ? ['Called by doctor', $visit->queueEntry?->called_at] : null,
            ['Dispensing', $cases->min('created_at')],
            ['Bill ready', $completedCase ?? $checkout?->created_at],
            ['Paid, completed', $visit->completed_at],
        ]);
        $times = array_values(array_map(fn (array $step): ?CarbonImmutable => $step[1] === null ? null : CarbonImmutable::parse($step[1]), $steps));
        $open = $visit->status === Visit::STATUS_REGISTERED;
        $out = [];
        foreach (array_values($steps) as $i => $step) {
            $at = $times[$i];
            $next = null;
            for ($j = $i + 1; $j < count($times); $j++) {
                if ($times[$j] !== null) {
                    $next = $times[$j];
                    break;
                }
            }
            $end = $next ?? ($open && $at !== null ? CarbonImmutable::now() : null);
            $out[] = [
                'what' => $step[0],
                'at' => $at?->setTimezone($branch->timezone)->format('g:i A'),
                'minutes' => $at !== null && $end !== null ? max(0, (int) $at->diffInMinutes($end)) : null,
            ];
        }

        return $out;
    }

    /** @return array<literal-string, literal-string> */
    private function tabPredicates(): array
    {
        // Shared by the list and the single aggregate, so tab membership cannot drift.
        return [
            'waiting' => "visits.status = 'registered' AND (EXISTS (SELECT 1 FROM queue_entries q WHERE q.visit_id = visits.id AND q.status = 'waiting') OR (visits.visit_type = 'otc' AND EXISTS (SELECT 1 FROM otc_queue_entries o WHERE o.visit_id = visits.id AND o.status = 'waiting')))",
            'serving' => "visits.status = 'registered' AND EXISTS (SELECT 1 FROM queue_entries q WHERE q.visit_id = visits.id AND q.status = 'serving')",
            'completed' => "visits.status = 'completed'",
            'cancelled' => "visits.status = 'cancelled'",
            // Clinic operation rebuild (owner, 21 Dec 2026): the prototype's OTC tab, every OTC visit of the day.
            'otc' => "visits.visit_type = 'otc'",
            'billing' => "visits.status = 'registered' AND EXISTS (SELECT 1 FROM consultation_checkouts checkout WHERE checkout.current_visit_guard = visits.id AND (checkout.route = 'billing' OR EXISTS (SELECT 1 FROM dispensary_cases dc WHERE dc.visit_id = visits.id AND dc.status = 'completed')))",
            // TRI-1b: consultations waiting with no triage yet (TRI-1 section 3, step 2). OTC visits never appear.
            'triage' => "visits.status = 'registered' AND visits.visit_type = 'consultation' AND EXISTS (SELECT 1 FROM queue_entries q WHERE q.visit_id = visits.id AND q.status = 'waiting') AND NOT EXISTS (SELECT 1 FROM visit_triage_assessments t WHERE t.visit_id = visits.id)",
        ];
    }

    /**
     * @param  Builder<Visit>  $query
     * @param  array<string, mixed>  $criteria
     * @return array<string, int>
     */
    private function tabCounts(Builder $query, User $actor, Branch $branch, array $criteria): array
    {
        $aggregate = (clone $query)->withoutEagerLoads()->select([])->selectRaw('COUNT(*) AS all_count');
        $predicates = $this->tabPredicates();
        if (! $actor->can('billing.view.branch')) {
            unset($predicates['billing']);
        }
        if (! $actor->can(TriagePermissions::RECORD_BRANCH)) {
            unset($predicates['triage']);
        }
        foreach ($predicates as $tab => $predicate) {
            $aggregate->selectRaw("COUNT(CASE WHEN {$predicate} THEN 1 END) AS {$tab}");
        }
        $row = (array) $aggregate->toBase()->first();
        $counts = ['all' => (int) $row['all_count']];
        foreach ($predicates as $tab => $predicate) {
            $counts[$tab] = (int) $row[$tab];
        }
        $dispensary = $this->dispensary->boardCount($actor, $branch, $criteria);
        if ($dispensary !== null) {
            $counts['dispensary'] = $dispensary;
        }

        return $counts;
    }

    /**
     * REG-STAGE4: "Today by branch", counts only, for an account that sees every branch. It needs `visits.view.branch` (to
     * open the board at all) and `branch_context.switch.organisation` (the rule Insights already uses for "all branches");
     * any other account gets null and no table. One grouped query covers every branch, and Waiting, With doctor and Done use
     * the same predicates as the board tabs, so the numbers cannot drift from them. Registered excludes cancelled visits.
     * Each branch's "today" is its own local day. The QR table needs `public_intakes.review.branch` as well.
     *
     * @return array{branches: list<array<string, mixed>>, totals: array<string, int>, qr: array{branches: list<array<string, mixed>>, total: int}|null}|null
     */
    public function branchesToday(User $actor): ?array
    {
        if (! $actor->can('visits.view.branch') || ! $actor->can('branch_context.switch.organisation')) {
            return null;
        }
        $branches = Branch::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'timezone']);
        $predicates = $this->tabPredicates();
        $rows = collect();
        if ($branches->isNotEmpty()) {
            $oldest = "MIN(CASE WHEN {$predicates['waiting']} THEN COALESCE("
                ."(SELECT q.queued_at FROM queue_entries q WHERE q.visit_id = visits.id AND q.status = 'waiting' LIMIT 1), "
                ."(SELECT o.queued_at FROM otc_queue_entries o WHERE o.visit_id = visits.id AND o.status = 'waiting' LIMIT 1)) END)";
            $rows = Visit::query()
                ->toBase()
                ->where('visits.organisation_id', $actor->organisation_id)
                ->where(function ($scope) use ($branches): void {
                    foreach ($branches as $branch) {
                        [$from, $to] = $this->dateRange($branch, []);
                        $scope->orWhere(fn ($one) => $one->where('visits.branch_id', $branch->id)->whereBetween('visits.registered_at', [$from, $to]));
                    }
                })
                ->select('visits.branch_id')
                ->selectRaw("COUNT(CASE WHEN visits.status <> 'cancelled' THEN 1 END) AS registered")
                ->selectRaw("COUNT(CASE WHEN {$predicates['waiting']} THEN 1 END) AS waiting")
                ->selectRaw("COUNT(CASE WHEN {$predicates['serving']} THEN 1 END) AS serving")
                ->selectRaw("COUNT(CASE WHEN {$predicates['completed']} THEN 1 END) AS completed")
                ->selectRaw("{$oldest} AS oldest_waiting_at")
                ->groupBy('visits.branch_id')
                ->get()
                ->keyBy('branch_id');
        }
        $now = now();
        $result = $branches->map(function (Branch $branch) use ($rows, $now): array {
            $row = $rows->get($branch->id);

            return [
                'code' => $branch->code,
                'name' => $branch->name,
                'registered' => (int) ($row->registered ?? 0),
                'waiting' => (int) ($row->waiting ?? 0),
                'serving' => (int) ($row->serving ?? 0),
                'completed' => (int) ($row->completed ?? 0),
                'longestWaitMinutes' => ($row->oldest_waiting_at ?? null) === null
                    ? null : max(0, (int) floor(CarbonImmutable::parse($row->oldest_waiting_at)->diffInMinutes($now, true))),
            ];
        })->values();

        $qr = null;
        if ($actor->can('public_intakes.review.branch')) {
            $pending = $branches->isEmpty() ? collect() : PublicPatientIntake::query()
                ->toBase()
                ->where('organisation_id', $actor->organisation_id)
                ->whereIn('branch_id', $branches->pluck('id'))
                ->whereIn('status', PublicIntakeReviewService::REVIEWABLE_STATUSES)
                ->selectRaw('branch_id, COUNT(*) AS pending')
                ->groupBy('branch_id')
                ->pluck('pending', 'branch_id');
            $qrRows = $branches->map(fn (Branch $branch): array => [
                'code' => $branch->code,
                'name' => $branch->name,
                'pending' => (int) ($pending[$branch->id] ?? 0),
            ])->values();
            $qr = ['branches' => array_values($qrRows->all()), 'total' => (int) $qrRows->sum('pending')];
        }

        return [
            'branches' => array_values($result->all()),
            'totals' => [
                'registered' => (int) $result->sum('registered'),
                'waiting' => (int) $result->sum('waiting'),
                'serving' => (int) $result->sum('serving'),
                'completed' => (int) $result->sum('completed'),
            ],
            'qr' => $qr,
        ];
    }

    /** @return array<string, mixed> */
    public function detail(User $actor, Visit $visit): array
    {
        Gate::forUser($actor)->authorize('view', $visit);
        $visit->load([
            'branch:id,code,name,timezone',
            // organisation_id: the patient policy reads it for the profile link; it is not sent to the page.
            'patient:id,organisation_id,patient_number,full_name,date_of_birth,sex',
            'assignedDoctor:id,name',
            'queueEntry:id,organisation_id,branch_id,visit_id,operational_date,queue_number,status,queued_at,called_at,returned_from_dispensary_at,removal_reason,lock_version',
            'otcQueueEntry:id,visit_id,queue_number,status,queued_at',
            'reasonAssignments.reason:id,public_id,name',
        ]);
        $visibleQueueEntry = $this->visibleQueueEntry($actor, $visit);
        $canSendToWaiting = $visit->status === Visit::STATUS_REGISTERED
            && (($visit->visit_type === 'consultation' && $visit->queueEntry === null)
                || ($visit->visit_type === 'otc'
                    && $visit->otcQueueEntry === null
                    && ! DispensaryCase::query()
                        ->where('visit_id', $visit->id)
                        ->where('case_type', DispensaryCase::TYPE_OTC)
                        ->exists()))
            && $actor->can('create', QueueEntry::class);

        return [
            'visitNumber' => $visit->visit_number,
            'patient' => [
                'patientNumber' => $visit->patient->patient_number,
                'fullName' => $visit->patient->full_name,
                'dateOfBirth' => $visit->patient->date_of_birth?->format('Y-m-d'),
                'sex' => $visit->patient->sex,
            ],
            'branch' => $visit->branch->only(['code', 'name', 'timezone']),
            'visitType' => $visit->visit_type,
            'status' => $visit->status,
            'priority' => $visit->priority,
            'visitReason' => $visit->visit_reason,
            'visitReasons' => $this->reasons->presentation($visit),
            'visitNote' => $visit->visit_note,
            'doctor' => $visit->assignedDoctor?->only(['id', 'name']),
            'coverage' => [
                'type' => $visit->coverage_type,
                'panelId' => $visit->panel_id,
                'panelName' => $visit->coverage_panel_name_snapshot,
                'memberReference' => $visit->coverage_member_reference,
                'panelNote' => $visit->coverage_type === 'panel' ? $visit->coverage_panel_note : null,
            ],
            'registeredAt' => $visit->registered_at->setTimezone($visit->branch->timezone)->toIso8601String(),
            'cancelledAt' => $visit->cancelled_at?->setTimezone($visit->branch->timezone)->toIso8601String(),
            'cancellationReason' => $visit->cancellation_reason,
            'lockVersion' => $visit->lock_version,
            // UX-2 (S1-005): whether the doctor has opened the consultation, so the visit page offers the
            // Medical certificates link only when that page can work. A boolean only; no clinical content.
            'hasConsultation' => $visit->visit_type === 'consultation' && $visit->clinicalEncounter()->exists(),
            // DSP-25: the Director's read-only entry to this visit's dispensary case (the review route records every open).
            'dispensaryReview' => $actor->can('dispensary.view_readonly.organisation')
                ? (($reviewCase = DispensaryCase::query()->where('organisation_id', $actor->organisation_id)->where('visit_id', $visit->id)->latest('id')->first(['public_id', 'status']))
                    ? ['url' => route('dispensary.review', $reviewCase->public_id), 'status' => $reviewCase->status]
                    : null)
                : null,
            // The Director's read-only entry to this visit's consultation (the review route records every open).
            'consultationReview' => $actor->can('consultations.view_readonly.organisation') && $visit->visit_type === 'consultation' && $visit->clinicalEncounter()->exists()
                ? ['url' => route('encounters.review', $visit->visit_number), 'status' => $visit->clinicalEncounter()->value('status')]
                : null,
            'queue' => $visibleQueueEntry ? [
                'queueNumber' => QueueNumberFormat::format($visibleQueueEntry->queue_number),
                'operationalDate' => $visibleQueueEntry->operational_date->toDateString(),
                'status' => $visibleQueueEntry->status,
                'queuedAt' => $visibleQueueEntry->queued_at->toIso8601String(),
                'calledAt' => $visibleQueueEntry->called_at?->toIso8601String(),
                // Page review (owner, 7 Dec 2026, layout B): why the patient left the queue (sent to dispensary or
                // billing), so the journey line and the queue card name the next step; no clinical content.
                'removalReason' => $visibleQueueEntry->removal_reason,
                'lockVersion' => $visibleQueueEntry->lock_version,
            ] : null,
            'can' => [
                // Layout B links, each only where the viewer may already open that page.
                'viewPatient' => Gate::forUser($actor)->allows('view', $visit->patient),
                'history' => $actor->can('visits.history.view.branch'),
                'openBilling' => ($actor->can('billing.view.branch') || $actor->can('billing.summary.branch'))
                    && ($visit->status === Visit::STATUS_COMPLETED
                        || ($visit->queueEntry?->status === QueueEntry::STATUS_REMOVED && $visit->queueEntry->removal_reason === 'sent_to_billing')),
                'update' => $actor->can('update', $visit),
                'cancel' => $actor->can('cancel', $visit),
                'sendToWaiting' => $canSendToWaiting,
                // TRI-1b: record or correct triage until the doctor starts the consultation.
                'triage' => $visit->visit_type === 'consultation' && $visit->status === Visit::STATUS_REGISTERED
                    && in_array($visit->queueEntry?->status, [QueueEntry::STATUS_WAITING, QueueEntry::STATUS_SERVING], true)
                    && ! $visit->clinicalEncounter()->exists() && $actor->can(TriagePermissions::RECORD_BRANCH),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function formOptions(User $actor, bool $rosterOnly = true): array
    {
        $branch = $this->activeBranch($actor);
        $date = now()->setTimezone($branch->timezone)->toDateString();
        $auto = $rosterOnly && $this->assignment->isAvailable($branch, CarbonImmutable::now());
        // Page review (owner, 6 Dec 2026): with Auto off the doctor cards still say who is free, how many wait and who
        // has no room, as the demo does; never sales or targets.
        $eligible = $auto ? null : $this->doctors->eligibleDoctors($branch, $date)->keyBy('id');
        $status = $eligible === null ? [] : $this->assignment->todayStatus($branch, $eligible);

        return [
            'branch' => $branch->only(['id', 'code', 'name', 'timezone']),
            'idempotencyKey' => (string) Str::uuid(),
            // AUTO-1: with automatic assignment available, only doctors on today's roster are offered, each with free or
            // busy and how many wait; sales and targets are never sent.
            'autoAssign' => $auto ? ['available' => true, 'enabled' => true, 'overrideReasons' => DoctorAssignmentService::OVERRIDE_REASONS]
                : ['available' => false, 'enabled' => $rosterOnly && $this->assignment->isEnabled($branch), 'overrideReasons' => []],
            'doctors' => $auto
                ? collect($this->assignment->recommend($actor, $branch, CarbonImmutable::now(), null)['list'])->values()
                : $eligible->map(fn (User $doctor, int $id): array => [
                    'id' => $id, 'name' => (string) $doctor->name, ...$status[$id],
                    'free' => $status[$id]['free'] && $status[$id]['room'],
                ])->values(),
            'panels' => Panel::query()->where('organisation_id', $actor->organisation_id)
                ->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * AUTO-1: who Auto would pick now (id and name only), or null when Auto is not available or has nobody.
     *
     * @return array{id: int, name: string}|null
     */
    public function recommendedDoctor(User $actor, mixed $patientNumber): ?array
    {
        $branch = $this->activeBranch($actor);
        $now = CarbonImmutable::now();
        if (! $this->assignment->isAvailable($branch, $now)) {
            return null;
        }
        $patientId = is_string($patientNumber) && $patientNumber !== ''
            ? Patient::query()->where('organisation_id', $actor->organisation_id)->where('patient_number', $patientNumber)->value('id') : null;
        $pick = $this->assignment->recommend($actor, $branch, $now, $patientId === null ? null : (int) $patientId, withSales: true);
        $doctor = collect($pick['list'])->firstWhere('id', $pick['doctorId']);

        return $doctor === null ? null : ['id' => (int) $doctor['id'], 'name' => (string) $doctor['name']];
    }

    /**
     * Clean Look: the Registration board drawn blurred and inert behind the Register visit dialog (and its New patient
     * step). Read only, and only for an account that may see the board; no other-branch counts and no QR intakes.
     *
     * @return array<string, mixed>|null
     */
    public function backdropBoard(User $actor): ?array
    {
        return $actor->can('viewAny', Visit::class) ? [
            'visits' => $this->search($actor, []),
            'options' => $this->consoleOptions($actor),
            'canCreate' => true,
            'branchesToday' => null,
            'qrIntakes' => null,
        ] : null;
    }

    /** @return array<string, mixed> */
    public function consoleOptions(User $actor): array
    {
        $branch = $this->activeBranch($actor);
        $date = now()->setTimezone($branch->timezone)->toDateString();

        return [
            'branch' => $branch->only(['id', 'code', 'name', 'timezone']),
            'doctors' => $this->doctors->eligibleDoctors($branch, $date)
                ->map->only(['id', 'name'])->values(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function recentPatients(User $actor): array
    {
        Gate::forUser($actor)->authorize('create', Visit::class);
        $branch = $this->activeBranch($actor);
        $limit = 20;

        $patientIds = Visit::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->where('status', Visit::STATUS_REGISTERED)
            ->select('patient_id')
            ->selectRaw('MAX(registered_at) AS last_registered_at')
            ->groupBy('patient_id')
            ->orderByDesc('last_registered_at')
            ->limit($limit)
            ->pluck('patient_id');

        if ($patientIds->count() < $limit) {
            $fallback = Patient::query()
                ->where('organisation_id', $actor->organisation_id)
                ->whereNotIn('id', $patientIds->all())
                ->latest('created_at')
                ->latest('id')
                ->limit($limit - $patientIds->count())
                ->pluck('id');
            $patientIds = $patientIds->concat($fallback);
        }

        $rankedPatientIds = [];
        foreach ($patientIds as $patientId) {
            $rankedPatientIds[] = (int) $patientId;
        }

        return $this->patients->summaries($actor, $rankedPatientIds);
    }

    /** @return array<string, mixed> */
    public function editOptions(User $actor, Visit $visit): array
    {
        Gate::forUser($actor)->authorize('update', $visit);
        // Edit visit keeps every eligible doctor, so a visit never loses its current doctor from the picker (AUTO-1).
        $options = $this->formOptions($actor, false);
        unset($options['idempotencyKey']);

        return $options;
    }

    private function activeBranch(User $actor): Branch
    {
        $branch = $this->branches->activeBranch($actor);
        if (! $branch) {
            throw ValidationException::withMessages(['branch' => 'Select an active authorised branch.']);
        }

        return $branch;
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    private function dateRange(Branch $branch, array $criteria): array
    {
        $today = now()->setTimezone($branch->timezone)->startOfDay();
        $from = filled($criteria['date_from'] ?? null)
            ? $today->createFromFormat('Y-m-d', (string) $criteria['date_from'], $branch->timezone)->startOfDay()
            : $today;
        $to = filled($criteria['date_to'] ?? null)
            ? $today->createFromFormat('Y-m-d', (string) $criteria['date_to'], $branch->timezone)->endOfDay()
            : $from->endOfDay();
        // Whole days, so a full 31-day month is accepted as the message says (page review, 4 Dec 2026).
        if ($to->lt($from) || $from->diffInDays($to->startOfDay()) > 30) {
            throw ValidationException::withMessages(['date_to' => 'Registration Console date range may not exceed 31 days.']);
        }

        return [$from->utc(), $to->utc()];
    }

    /**
     * @param  array<int, int>  $eligibleDoctorIds
     * @param  array<string, array{update: bool, cancel: bool}>  $actionHints
     * @param  Collection<int, DispensaryCase>  $cases
     * @param  \Closure(QueueEntry):array{view:bool,call:bool}  $queueHints
     * @return array<string, mixed>
     */
    private function row(
        User $actor,
        Visit $visit,
        Branch $branch,
        array $eligibleDoctorIds,
        array &$actionHints,
        ?ConsultationCheckout $checkout,
        Collection $cases,
        \Closure $queueHints,
    ): array {
        $visibleQueueEntry = $this->visibleQueueEntry($actor, $visit, $queueHints);
        $visibleQueueStatus = $visibleQueueEntry instanceof QueueEntry ? $visibleQueueEntry->status : 'none';
        $actionKey = $visit->status.':'.$visibleQueueStatus;
        $doctorEligible = $visit->assigned_doctor_user_id !== null
            && in_array($visit->assigned_doctor_user_id, $eligibleDoctorIds, true);
        $canCall = $visibleQueueEntry?->status === QueueEntry::STATUS_WAITING
            && $doctorEligible
            && $queueHints($visibleQueueEntry)['call'];
        $canOpenEncounter = $visibleQueueEntry?->status === QueueEntry::STATUS_SERVING
            && $doctorEligible
            && $actor->is_active
            && $actor->hasRole('resident_doctor')
            && $actor->can('encounters.start.own')
            && $visit->assigned_doctor_user_id === $actor->id;
        $otcEntry = $visit->visit_type === 'otc' ? $visit->otcQueueEntry : null;
        $otcWaiting = $otcEntry?->status === OtcQueueEntry::STATUS_WAITING;
        $durationMinutes = match ($visibleQueueEntry?->status) {
            QueueEntry::STATUS_WAITING => max(0, (int) $visibleQueueEntry->queued_at->diffInMinutes(now()->utc())),
            QueueEntry::STATUS_SERVING => $visibleQueueEntry->called_at
                ? max(0, (int) $visibleQueueEntry->called_at->diffInMinutes(now()->utc()))
                : null,
            default => null,
        };
        if ($otcWaiting) {
            $durationMinutes = max(0, (int) $otcEntry->queued_at->diffInMinutes(now()->utc()));
        }
        $actions = $actionHints[$actionKey] ??= $this->visitPolicy->actionHints($actor, $visit);
        $activeHold = $visit->clinicalEncounter?->holds
            ->first(fn ($hold): bool => $hold->resumed_at === null);
        // DS-01b-3: an OTC visit has no checkout; its Dispensary case is the source Billing reads.
        $otcCase = $visit->visit_type === 'otc' ? $cases->firstWhere('case_type', DispensaryCase::TYPE_OTC) : null;
        $otcOpen = $otcCase !== null && $otcCase->status !== DispensaryCase::STATUS_COMPLETED;
        $consultationCase = $visit->visit_type === 'consultation' && $visit->status === Visit::STATUS_REGISTERED
            && DispensaryDirectoryService::canView($actor)
            ? $cases->first(fn (DispensaryCase $case): bool => $case->case_type === DispensaryCase::TYPE_CONSULTATION
                && in_array($case->status, [DispensaryCase::STATUS_PENDING, DispensaryCase::STATUS_DISPENSING, DispensaryCase::STATUS_AWAITING_DOCTOR_CHECK], true))
            : null;
        $openCase = $otcOpen ? $otcCase : $consultationCase;
        $canBilling = $actor->can('billing.view.branch') && ($visit->status === Visit::STATUS_COMPLETED || ($otcCase !== null && ! $otcOpen) || ($checkout !== null && ($checkout->route === 'billing'
            || $cases->contains('status', 'completed'))));
        // Prototype "N min here": minutes since the open step began (dispensing case opened, or the bill became due).
        $billingSince = $visit->status === Visit::STATUS_REGISTERED && $canBilling
            ? ($cases->where('status', DispensaryCase::STATUS_COMPLETED)->max('updated_at') ?? $checkout?->created_at)
            : null;
        // $consultationCase is null when no case is open; PHPStan reads the collection first() as never null.
        // @phpstan-ignore-next-line
        $stepSince = $openCase?->created_at ?? $billingSince;
        if ($durationMinutes === null && $stepSince !== null && $activeHold === null) {
            $durationMinutes = max(0, (int) CarbonImmutable::parse($stepSince)->diffInMinutes(now()->utc()));
        }

        return [
            'callHold' => $visit->getRelation('callReadiness'),
            // TRI-1c: { zone, triaged } or null when this viewer may not see the zone; never a reading.
            'triage' => $visit->relationLoaded('triageZone') ? $visit->getRelation('triageZone') : null,
            'canWhatsapp' => VisitWhatsAppEligibility::allows($actor, $visit, $branch),
            'visitNumber' => $visit->visit_number,
            'patientNumber' => $visit->patient->patient_number,
            'patientName' => $visit->patient->full_name,
            // Prototype row line "KP-000877 · 45 M · Cough and flu": age in years and the sex initial.
            'patientAgeSex' => self::ageSex($visit->patient->date_of_birth, $visit->patient->sex, $branch->timezone),
            'visitType' => $visit->visit_type,
            'registeredAt' => $visit->registered_at->setTimezone($branch->timezone)->format('H:i'),
            'registeredAtDate' => $visit->registered_at->setTimezone($branch->timezone)->format('Y-m-d'),
            'carryOver' => $visit->status === Visit::STATUS_REGISTERED
                && $visit->registered_at->lt(now()->setTimezone($branch->timezone)->startOfDay()),
            'visitReasonExcerpt' => ($summary = $this->reasons->summary($visit)) ? Str::limit($summary, 80) : null,
            'visitNote' => $visit->visit_note,
            'doctorName' => $visit->assignedDoctor?->name,
            'panelNote' => $visit->coverage_type === 'panel' ? $visit->coverage_panel_note : null,
            'coverageLabel' => $visit->coverage_type === 'panel'
                ? $visit->coverage_panel_name_snapshot : 'Self-pay',
            'priority' => $visit->priority,
            'status' => $visit->status,
            'queueNumber' => $visibleQueueEntry ? QueueNumberFormat::format($visibleQueueEntry->queue_number) : ($otcEntry ? QueueNumberFormat::format($otcEntry->queue_number, QueueNumberFormat::OTC) : null),
            'queueStatus' => $visibleQueueEntry->status ?? ($otcWaiting ? OtcQueueEntry::STATUS_WAITING : null),
            'queueRemovalReason' => $visibleQueueEntry?->removal_reason,
            'isHeld' => $activeHold !== null,
            'holdStartedAt' => $activeHold?->held_at->toIso8601String(),
            'durationMinutes' => $durationMinutes,
            'visitLockVersion' => $visit->lock_version,
            // Owner, 21 Dec 2026 (card A, as in the prototype): from the board, an open visit's bill opens as the pay
            // pop-up over the board (?pay=1); a completed visit opens its Billing page as before.
            'billingUrl' => $canBilling
                ? route('billing.show', $visit->status === Visit::STATUS_COMPLETED ? $visit : [$visit, 'pay' => 1])
                : null,
            'dispensaryStatus' => $openCase?->status,
            'dispensaryUrl' => $openCase && DispensaryDirectoryService::canView($actor) ? route('dispensary.show', $openCase->public_id) : null,
            // TRI-1b: the triage form, for CA and CA Supervisor while the consultation is Waiting.
            'triageUrl' => $visit->visit_type === 'consultation' && $visit->status === Visit::STATUS_REGISTERED
                && $visit->queueEntry?->status === QueueEntry::STATUS_WAITING && $actor->can(TriagePermissions::RECORD_BRANCH)
                ? route('visits.triage.show', $visit) : null,
            'historyUrl' => $this->history->available($actor, $visit) ? route('visits.invoice', $visit) : null,
            'awaitingBilling' => $canBilling && $visit->status === Visit::STATUS_REGISTERED,
            'completedAt' => $visit->completed_at?->setTimezone($branch->timezone)->format('j M Y, g:i A'),
            'queueLockVersion' => $visibleQueueEntry?->lock_version,
            'returnedFromDispensary' => $visibleQueueEntry?->status === QueueEntry::STATUS_SERVING
                && $visibleQueueEntry->returned_from_dispensary_at !== null,
            'can' => [
                'viewPatient' => Gate::forUser($actor)->allows('view', $visit->patient),
                'update' => $actions['update'],
                'cancel' => $actions['cancel'],
                'sendToWaiting' => $visit->status === Visit::STATUS_REGISTERED
                    && (($visit->visit_type === 'consultation' && $visit->queueEntry === null) || ($visit->visit_type === 'otc' && $otcEntry === null && $otcCase === null))
                    && Gate::forUser($actor)->allows('create', QueueEntry::class),
                'callDispensary' => $otcWaiting && $actor->can('dispensary.start.branch'),
                'call' => $canCall,
                'openConsultation' => $canOpenEncounter,
                'openBilling' => $canBilling,
                'dispense' => $visit->visit_type === 'otc' && $visit->status === Visit::STATUS_REGISTERED && $otcCase === null && $actor->can('dispensary.otc.create.branch'),
                'openDispensary' => $openCase !== null && DispensaryDirectoryService::canView($actor),
            ],
        ];
    }

    public static function ageSex(mixed $dateOfBirth, ?string $sex, string $timezone): ?string
    {
        $initial = match ($sex) {
            'male' => 'M',
            'female' => 'F',
            default => null,
        };
        $age = $dateOfBirth === null ? null : (int) CarbonImmutable::parse($dateOfBirth)->diffInYears(CarbonImmutable::now($timezone));
        $parts = array_filter([$age === null ? null : (string) $age, $initial], fn (?string $part): bool => $part !== null);

        return $parts === [] ? null : implode(' ', $parts);
    }

    private function visibleQueueEntry(User $actor, Visit $visit, ?\Closure $queueHints = null): ?QueueEntry
    {
        $entry = $visit->queueEntry;
        if (! $entry) {
            return null;
        }

        $entry->setRelation('visit', $visit);

        return ($queueHints ? $queueHints($entry)['view'] : Gate::forUser($actor)->allows('view', $entry)) ? $entry : null;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
