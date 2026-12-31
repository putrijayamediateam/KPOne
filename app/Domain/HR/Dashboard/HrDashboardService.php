<?php

namespace App\Domain\HR\Dashboard;

use App\Domain\Audit\AuditRecorder;
use App\Domain\HR\Approvals\HrWaiting;
use App\Domain\HR\Attendance\ClockPermissions;
use App\Domain\HR\Attendance\Models\ClockSession;
use App\Domain\HR\Attendance\Models\OvertimeRequest;
use App\Domain\HR\Attendance\Services\AttendanceDays;
use App\Domain\HR\Attendance\Services\AttendanceSettingsService;
use App\Domain\HR\Credentials\CredentialPermissions;
use App\Domain\HR\Credentials\Services\CredentialService;
use App\Domain\HR\Credentials\Services\WorkPermits;
use App\Domain\HR\Leave\LeavePermissions;
use App\Domain\HR\Leave\Models\LeaveRequest;
use App\Domain\HR\Leave\Services\LeaveCalendar;
use App\Domain\HR\Records\Models\BankDetail;
use App\Domain\HR\Records\Models\Worker;
use App\Domain\HR\Records\RecordPermissions;
use App\Domain\HR\Roster\Models\RosterShift;
use App\Domain\HR\Roster\OnDutyShift;
use App\Domain\HR\Roster\RosterPermissions;
use App\Domain\HR\Roster\Services\MinimumStaffingService;
use App\Domain\HR\Roster\Services\RosterOnDuty;
use App\Domain\HR\Roster\Services\RosterPageService;
use App\Domain\HR\Roster\Services\RosterRules;
use App\Domain\HR\Sops\Services\SopsPageService;
use App\Domain\HR\Sops\SopPermissions;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * HR-9 HR dashboard (design note docs/teams/hr/HR-9-DESIGN.md). One read-only page of aggregates built from what HR-1
 * to HR-3 already store: who is rostered, clocked in or on leave today per branch, and a month summary. It writes
 * nothing except one structural audit row, sends nothing and stores nothing. Each section needs its own existing
 * permission (roster, attendance review, leave management); the Director and the HR Manager hold all three. No salary,
 * no leave type or reason and no score of a person ever appears here.
 */
final class HrDashboardService
{
    /** At most this many names on one "today" list; the full count is always shown. */
    public const MAX_NAMES = 200;

    public const MONTHS_BACK = 11;

    public function __construct(
        private AttendanceDays $days,
        private AttendanceSettingsService $settings,
        private MinimumStaffingService $minimums,
        private RosterPageService $roster,
        private LeaveCalendar $leave,
        private AuditRecorder $audit,
        private StaffCostService $cost,
        private RosterOnDuty $onDuty,
        private SopsPageService $sops,
        private HrPriorityActions $priorities,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(User $actor, array $query): array
    {
        $actor = User::query()->whereKey($actor->id)->with(['roles.permissions', 'permissions'])->first();
        if (! $actor || ! $actor->is_active) {
            throw new AuthorizationException('You may not open the HR dashboard.');
        }
        $can = [
            'roster' => $actor->can(RosterPermissions::MANAGE),
            'attendance' => $actor->can(ClockPermissions::REVIEW),
            'leave' => $actor->can(LeavePermissions::MANAGE),
        ];
        if (! in_array(true, $can, true)) {
            throw new AuthorizationException('You may not open the HR dashboard.');
        }
        $branches = Branch::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)->orderBy('name')->get();
        $now = CarbonImmutable::now('UTC');
        $months = $this->monthOptions($now);
        $month = $this->month($query['month'] ?? null, $months);
        // HR-9b: the clinic-wide staff cost is for the Director and HR Manager, never per person or branch (StaffCostService).
        $staffCost = $this->cost->forMonth($actor, $month);
        $sections = array_keys(array_filter($can));
        if ($staffCost !== null) {
            $sections[] = 'staff_cost';
        }
        $this->audit->record('hr.dashboard.viewed', null, ['branch_ids' => $branches->pluck('id')->all(), 'month' => $month, 'sections' => $sections], $actor);

        $names = $this->names($actor->organisation_id);
        $cards = array_values($branches->map(fn (Branch $branch): array => [
            'id' => $branch->id,
            'name' => $branch->name,
            'today' => $this->today($actor, $branch, $now, $can, $names),
            'month' => $this->monthFigures($actor, $branch, $month, $now, $can),
        ])->all());

        $attention = $this->attention($actor);
        $waiting = $this->priorities->waiting($actor);

        return [
            'can' => $can,
            'now' => $now->setTimezone('Asia/Kuala_Lumpur')->format('j M Y, g:i A'),
            'month' => $month,
            'months' => $months,
            'attendanceSettingsSaved' => $this->settings->forDate($actor->organisation_id, CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString()) !== null,
            'staffCost' => $staffCost,
            // HR-21: how many work permits are expiring or expired, clinic-wide (credential managers only).
            'workPermits' => $actor->can(CredentialPermissions::MANAGE)
                ? count(WorkPermits::due((int) $actor->organisation_id, app(CredentialService::class)->today((int) $actor->organisation_id)))
                : null,
            'attention' => $attention,
            // The "To decide" tile: the same requests as the first Priority actions line.
            'toDecide' => (int) array_sum(array_column($waiting, 'count')),
            // Owner, 28 Dec 2026 (HR prototype): what to do today, this week and soon.
            'priorities' => $this->priorities->for($actor, $cards, $now->setTimezone('Asia/Kuala_Lumpur')->toDateString(), $waiting, $attention),
            'branches' => $cards,
        ];
    }

    /**
     * Page review 2026-12-08 (owner): "Needs attention" counts, clinic-wide, each only for a viewer who may act on it
     * (null otherwise). The same "waiting" rules as the owning pages, so the numbers cannot drift from them.
     *
     * @return array{corrections: int|null, overtime: int|null, sops: int|null, accountsToConfirm: int|null}
     */
    private function attention(User $actor): array
    {
        return [
            'corrections' => $actor->can(ClockPermissions::REVIEW) ? HrWaiting::corrections($actor)->count() : null,
            'overtime' => $actor->can(ClockPermissions::OVERTIME_APPROVE) ? HrWaiting::overtime($actor)->count() : null,
            'sops' => $actor->can(SopPermissions::MANAGE) ? $this->sops->notAcknowledged($actor) : null,
            // A bank change is confirmed by someone other than the person who entered it and the worker it belongs to.
            'accountsToConfirm' => $actor->can(RecordPermissions::MANAGE)
                ? BankDetail::query()->where('organisation_id', $actor->organisation_id)->where('status', 'waiting')
                    ->where('entered_by_user_id', '<>', $actor->id)
                    ->whereNotIn('worker_id', Worker::query()->select('id')->where('user_id', $actor->id))->count()
                : null,
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private function monthOptions(CarbonImmutable $now): array
    {
        $first = $now->setTimezone('Asia/Kuala_Lumpur')->startOfMonth();
        $out = [];
        for ($i = 0; $i <= self::MONTHS_BACK; $i++) {
            $m = $first->subMonthsNoOverflow($i);
            $out[] = ['value' => $m->format('Y-m'), 'label' => $m->format('F Y')];
        }

        return $out;
    }

    /** @param list<array{value: string, label: string}> $months */
    private function month(mixed $value, array $months): string
    {
        return is_string($value) && in_array($value, array_column($months, 'value'), true) ? $value : $months[0]['value'];
    }

    /** @return array<int, string> */
    private function names(int $organisationId): array
    {
        // Active staff only: a person who left with a surviving shift, session or leave is not listed by name.
        return User::query()->where('organisation_id', $organisationId)->where('is_active', true)->pluck('name', 'id')->map(fn ($n): string => (string) $n)->all();
    }

    /**
     * @param  array<string, bool>  $can
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private function today(User $actor, Branch $branch, CarbonImmutable $now, array $can, array $names): array
    {
        $localToday = $now->setTimezone($branch->timezone)->startOfDay();
        $out = ['date' => $localToday->format('D j M'), 'rostered' => null, 'clockedIn' => null, 'onLeave' => null, 'staffing' => null];
        $onShift = null;
        if ($can['roster']) {
            // HR-22a: the same answer Queue and AUTO-1 get (approved weeks, active accounts, leave covering now removed). The
            // names map still decides who is listed by name; on-call people show on their own line and never count as the
            // doctor on duty (HR-20).
            $onShift = collect($this->onDuty->onDutyNow($branch, $now))->filter(fn (OnDutyShift $s): bool => isset($names[$s->userId]))->values();
            $onCall = collect($this->onDuty->onCallNowForHrDashboard($branch, $now))->filter(fn (OnDutyShift $s): bool => isset($names[$s->userId]))->values();
            $doctors = $onShift->filter(fn (OnDutyShift $s): bool => $s->isDoctor)->pluck('userId')->unique()->count();
            $out['rostered'] = [
                'in' => null,
                'count' => $onShift->pluck('userId')->unique()->count(),
                'doctors' => $doctors,
                'people' => $onShift->unique('userId')->take(self::MAX_NAMES)->map(fn (OnDutyShift $s): array => [
                    'name' => $names[$s->userId],
                    'role' => $this->roleLabel($s->roles),
                    'until' => $s->endsAt->setTimezone($s->timezone)->format('g:i A'),
                ])->values()->all(),
                // Only when someone is on now: a closed or quiet branch is not "without a doctor".
                'noDoctor' => $onShift->isNotEmpty() && $doctors === 0,
                'onCallCount' => $onCall->pluck('userId')->unique()->count(),
                'onCall' => $onCall->unique('userId')->take(self::MAX_NAMES)->map(fn (OnDutyShift $s): array => [
                    'name' => $names[$s->userId],
                    'role' => $this->roleLabel($s->roles),
                    'until' => $s->endsAt->setTimezone($s->timezone)->format('g:i A'),
                ])->values()->all(),
            ];
            $out['staffing'] = $this->staffing($actor, $branch, $localToday);
        }
        if ($can['attendance']) {
            $open = ClockSession::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->whereNull('clock_out_at')
                ->where('clock_in_at', '>=', $now->subHours(16))->orderBy('clock_in_at')->get();
            $active = $open->filter(fn (ClockSession $s): bool => isset($names[$s->user_id]));
            if ($onShift !== null) {
                // How many of the people rostered now have clocked in ("4 of 5 in"); someone clocked in without a shift is not one.
                $out['rostered']['in'] = $onShift->pluck('userId')->unique()->intersect($active->pluck('user_id'))->count();
            }
            $out['clockedIn'] = [
                'count' => $active->pluck('user_id')->unique()->count(),
                'people' => $active->unique('user_id')->take(self::MAX_NAMES)->map(fn (ClockSession $s): array => [
                    'name' => $names[$s->user_id],
                    'since' => $s->clock_in_at->setTimezone($s->timezone)->format('g:i A'),
                ])->values()->all(),
            ];
        }
        if ($can['leave']) {
            // Leave slots are branch-local wall-clock times (LeaveCalendar::utcSlots), so compare with the branch's local now.
            $localNow = $now->setTimezone($branch->timezone)->format('Y-m-d H:i:s');
            $requests = LeaveRequest::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->where('status', 'approved')
                ->where('slot_start', '<=', $localNow)->where('slot_end', '>', $localNow)->get()->filter(fn (LeaveRequest $r): bool => isset($names[$r->user_id]));
            $out['onLeave'] = [
                'count' => $requests->pluck('user_id')->unique()->count(),
                // Name and "On leave" or "half day" only: never the leave type or the reason.
                'people' => $requests->unique('user_id')->take(self::MAX_NAMES)->map(fn (LeaveRequest $r): array => [
                    'name' => $names[$r->user_id],
                    'half' => $r->halves === 1 && $r->start_date->equalTo($r->end_date),
                ])->values()->all(),
            ];
        }

        return $out;
    }

    /**
     * Enough or Short for today, by the Planner's own rule (RosterPageService::shortfalls; HR's decision: matching the
     * Planner matters more than a session refinement): the people on each session's shifts today, by role, against that
     * session's minimum. A branch with no shifts that does not work today shows nothing (state "closed"), because
     * minimums apply to every day (a known HR-1 limit).
     *
     * @return array<string, mixed>
     */
    private function staffing(User $actor, Branch $branch, CarbonImmutable $localToday): array
    {
        $shifts = $this->shiftsOn($actor->organisation_id, $branch, $localToday, $localToday);
        if ($shifts->isEmpty()) {
            $working = $this->leave->workingDays($branch);

            return ['state' => $working !== null && ! in_array($localToday->dayOfWeekIso, $working, true) ? 'closed' : 'no_roster', 'messages' => []];
        }
        if (collect($this->minimums->minimums($branch))->flatten()->sum() <= 0) {
            return ['state' => 'not_set', 'messages' => []];
        }
        $gaps = $this->gaps($branch, $localToday, $shifts);

        return ['state' => $gaps === [] ? 'enough' : 'short', 'messages' => array_map(fn (array $g): string => $g['message'], $gaps)];
    }

    /**
     * @param  Collection<int, RosterShift>  $shifts
     * @return list<array{date: string, day: string, message: string}>
     */
    private function gaps(Branch $branch, CarbonImmutable $from, Collection $shifts): array
    {
        $people = User::query()->with('roles')->whereIn('id', $shifts->pluck('staff_user_id')->unique())->get()->keyBy('id');

        // The Planner's check looks at 7 days from its start date; only the day asked for counts here.
        return array_values(array_filter($this->roster->shortfalls($branch, $from, $shifts, $people), fn (array $g): bool => $g['date'] === $from->toDateString()));
    }

    /** @return Collection<int, RosterShift> approved shifts that start on a branch-local date in [$from, $to] */
    private function shiftsOn(int $organisationId, Branch $branch, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->days->shifts($organisationId, [], $from, $to, $branch->id);
    }

    /**
     * @param  array<string, bool>  $can
     * @return array<string, mixed>
     */
    private function monthFigures(User $actor, Branch $branch, string $month, CarbonImmutable $now, array $can): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, $branch->timezone);
        $end = $start->endOfMonth()->startOfDay();
        $today = $now->setTimezone($branch->timezone)->startOfDay();
        $out = ['attendance' => null, 'overtime' => null, 'leave' => null, 'shortfallDays' => null];
        if ($can['attendance']) {
            $out['attendance'] = $this->attendance($actor, $branch, $start, $end);
            $out['overtime'] = ['approvedMinutes' => (int) OvertimeRequest::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                ->where('status', 'approved')->whereDate('local_date', '>=', $start->toDateString())->whereDate('local_date', '<=', $end->toDateString())->sum('minutes_approved')];
        }
        if ($can['leave']) {
            $out['leave'] = $this->leaveDays($actor, $branch, $start, $end);
        }
        if ($can['roster']) {
            $out['shortfallDays'] = $this->shortfallDays($actor, $branch, $start, $end->min($today));
        }

        return $out;
    }

    /** @return array<string, int> */
    private function attendance(User $actor, Branch $branch, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $sessions = ClockSession::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->whereDate('local_date', '>=', $start->toDateString())->whereDate('local_date', '<=', $end->toDateString())->orderBy('clock_in_at')->get();
        $rows = $this->days->rows($actor->organisation_id, $sessions, $this->shiftsOn($actor->organisation_id, $branch, $start, $end));
        $count = ['late' => 0, 'left_early' => 0, 'no_clock_in' => 0, 'no_clock_out' => 0];
        foreach ($rows as $row) {
            foreach ($row['flags'] as $flag) {
                if (isset($count[$flag['code']])) {
                    $count[$flag['code']]++;
                }
            }
        }

        return ['daysClocked' => $sessions->count(), 'late' => $count['late'], 'leftEarly' => $count['left_early'], 'noClockIn' => $count['no_clock_in'], 'noClockOut' => $count['no_clock_out']];
    }

    /**
     * Days of approved leave that fall in the month, counted as the leave screens count them (half days included).
     *
     * @return array{days: float|int, people: int}|null
     */
    private function leaveDays(User $actor, Branch $branch, CarbonImmutable $start, CarbonImmutable $end): ?array
    {
        $requests = LeaveRequest::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $end->toDateString())->whereDate('end_date', '>=', $start->toDateString())->get();
        $halves = 0;
        try {
            foreach ($requests as $r) {
                $from = CarbonImmutable::parse($r->start_date->toDateString());
                $to = CarbonImmutable::parse($r->end_date->toDateString());
                $clampedFrom = $from->lessThan($start->startOfDay()) ? $start->startOfDay() : $from;
                $clampedTo = $to->greaterThan($end) ? $end : $to;
                $startPart = $clampedFrom->equalTo($from) ? $r->start_part : 'full';
                $endPart = $clampedTo->equalTo($to) ? $r->end_part : 'full';
                $halves += $this->leave->measure($branch, $clampedFrom, $clampedTo, $startPart, $endPart)['halves'];
            }
        } catch (ValidationException) {
            return null; // Working days are not set up for this branch.
        }

        return ['days' => $halves / 2, 'people' => $requests->pluck('user_id')->unique()->count()];
    }

    /** Days up to today with someone rostered and a minimum not met, by the Planner's rule. */
    private function shortfallDays(User $actor, Branch $branch, CarbonImmutable $start, CarbonImmutable $end): ?int
    {
        if ($end->lessThan($start) || collect($this->minimums->minimums($branch))->flatten()->sum() <= 0) {
            return null;
        }
        $shifts = $this->shiftsOn($actor->organisation_id, $branch, $start, $end);
        $days = 0;
        for ($d = $start; $d->lessThanOrEqualTo($end); $d = $d->addDay()) {
            $dayShifts = $shifts->filter(fn (RosterShift $s): bool => $s->starts_at->setTimezone($branch->timezone)->toDateString() === $d->toDateString());
            if ($dayShifts->isNotEmpty() && $this->gaps($branch, $d, $dayShifts) !== []) {
                $days++;
            }
        }

        return $days;
    }

    /** @param list<string> $roles */
    private function roleLabel(array $roles): string
    {
        foreach (array_keys(RosterRules::ROLE_LABELS) as $role) {
            if (in_array($role, $roles, true)) {
                return RosterRules::ROLE_LABELS[$role];
            }
        }

        return 'Staff';
    }
}
