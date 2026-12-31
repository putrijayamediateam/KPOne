<?php

namespace App\Domain\HR\Attendance\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\HR\Approvals\HrWaiting;
use App\Domain\HR\Attendance\ClockPermissions;
use App\Domain\HR\Attendance\Models\AttendanceCorrection;
use App\Domain\HR\Attendance\Models\ClockSession;
use App\Domain\HR\Attendance\Photos\ClockPhotoLabels;
use App\Domain\HR\Attendance\Photos\ClockPhotoStorageReport;
use App\Domain\HR\Leave\Models\LeaveRequest;
use App\Domain\HR\Payroll\Services\LateAfterLock;
use App\Domain\HR\Roster\Models\RosterShift;
use App\Domain\HR\Roster\Services\RosterRules;
use App\Domain\Identity\Models\StaffBranchAssignment;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** HR-3a page props for /hr/attendance: My attendance, Review and Settings. Read only. */
final class AttendancePageService
{
    public function __construct(private BranchAccessService $branches, private AttendanceDays $days, private AttendanceSettingsService $settings, private OvertimePageService $overtime, private AttendanceTotals $totals,
        private LocationCheckService $location, private ClockPhotoStorageReport $photoStorage) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(User $actor, array $query): array
    {
        $canClock = $actor->can(ClockPermissions::CLOCK_OWN);
        $canReview = $actor->can(ClockPermissions::REVIEW);
        $canApprove = $actor->can(ClockPermissions::OVERTIME_APPROVE);
        $tabs = array_keys(array_filter(['my' => $canClock, 'review' => $canReview, 'overtime' => $canApprove || $canReview, 'summary' => $canReview, 'settings' => $canReview]));
        // Owner, 28 Dec 2026: a manager opens on the clinic's attendance; their own is My Employment (tab=my).
        $tab = in_array($query['tab'] ?? null, $tabs, true) ? (string) $query['tab'] : ($canReview ? 'review' : ($tabs[0] ?? 'my'));
        // Review and Overtime are one page now; both addresses still open it. Summary is its Week and Month view.
        $team = $canReview && in_array($tab, ['review', 'overtime', 'summary'], true);

        return [
            'tab' => $tab,
            'tabs' => $tabs,
            'kinds' => collect(CorrectionService::KINDS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            'reasons' => collect(CorrectionService::REASONS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            'rejectReasons' => collect(CorrectionService::REJECT_REASONS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            'pendingCount' => $canReview ? HrWaiting::corrections($actor)->count() : 0,
            'overtimeOptions' => $this->overtime->options(),
            'overtimePendingCount' => $canApprove ? $this->overtime->pendingCount($actor) : 0,
            'my' => $canClock ? $this->my($actor) : null,
            'show' => in_array($query['show'] ?? null, ['decide', 'decided'], true) ? $query['show'] : ($tab === 'overtime' ? (isset($query['month']) ? 'decided' : 'decide') : null),
            'review' => $team ? $this->review($actor, $tab === 'summary' ? ['branch' => $query['branch'] ?? null] : $query) : null,
            'overtime' => $team || ($canApprove && $tab === 'overtime') ? $this->overtime->overtimeTab($actor, $query) : null,
            'summary' => $canReview && $tab === 'summary' ? $this->overtime->summaryTab($actor, $query) : null,
            'settings' => $canReview && $tab === 'settings' ? [...$this->settingsPage($actor), 'overtime' => $this->overtime->settingsCard($actor),
                // HR-16a: only the Director turns the location check on or off.
                'location' => $actor->can(ClockPermissions::LOCATION_MANAGE) ? $this->location->settingsCard($actor) : null,
                // HR-PHOTO-STORAGE: counts only, for the same viewers as the Settings tab (Director, HR Manager).
                'photoStorage' => $this->photoStorage->card($actor->organisation_id)] : null,
        ];
    }

    /**
     * The clock-in screen's own panel (owner, 31 Dec 2026): the person's first name, the branch the press goes to and the
     * shift it belongs to. A clock-out follows the shift its session is matched to, as Review does.
     *
     * @return array{firstName: string, branch: string|null, shift: array{startsAt: string, endsAt: string, onCall: bool}|null, graceMinutes: int}
     */
    public function pressPanel(User $actor, string $state): array
    {
        $branch = $this->branches->activeBranch($actor);
        $now = CarbonImmutable::now('UTC');
        $today = $branch === null ? $this->settings->today($actor->organisation_id) : $now->setTimezone($branch->timezone)->startOfDay();
        $open = $state === 'in' ? ClockSession::query()->where('user_id', $actor->id)->where('status', 'open')->first() : null;
        if ($open !== null) {
            $branch = $open->branch;
            $shift = $this->days->matchedShift($open);
        } else {
            // The shift that is on or next; an overnight one from yesterday counts until it ends. After the last one, today's last.
            $shifts = $this->days->shifts($actor->organisation_id, [$actor->id], $today->subDay(), $today);
            $shift = $shifts->first(fn (RosterShift $s): bool => $s->ends_at->greaterThan($now))
                ?? $shifts->last(fn (RosterShift $s): bool => $s->starts_at->setTimezone($s->timezone)->toDateString() === $today->toDateString());
        }

        return [
            // "Nur Aina" and "Mohd Faiz", never "Nur" or "Mohd" alone.
            'firstName' => preg_match('/^((Nur|Nurul|Siti|Muhammad|Muhamad|Mohamad|Mohammad|Mohd|Dr\.?)\s+)?\S+/iu', trim($actor->name), $name) === 1 ? $name[0] : '',
            'branch' => $branch?->name,
            'shift' => $shift === null ? null : ['startsAt' => $shift->starts_at->toIso8601String(), 'endsAt' => $shift->ends_at->toIso8601String(),
                'onCall' => RosterRules::isOnCall($shift->session_type)],
            'graceMinutes' => $this->settings->forDate($actor->organisation_id, $today)->graceMinutes ?? 0,
        ];
    }

    /** @return array<string, mixed> */
    private function my(User $actor): array
    {
        $branch = $this->branches->activeBranch($actor);
        $zone = $branch !== null ? $branch->timezone : $this->settings->today($actor->organisation_id)->getTimezone()->getName();
        $now = CarbonImmutable::now('UTC');
        $today = $now->setTimezone($zone)->startOfDay();
        $assigned = $branch !== null && app(AttendanceSupport::class)->assigned($actor, $branch, $today);
        $open = ClockSession::query()->where('user_id', $actor->id)->where('status', 'open')->first();
        $stale = $open !== null && ($open->clock_in_at->lessThan($now->subHours(AttendanceSupport::MAX_SESSION_HOURS)) || $this->days->forgottenBeforeNextShift($open, $now));

        $weekStart = $today->startOfWeek(CarbonImmutable::MONDAY);
        $from = $today->subDays(31)->min($weekStart);
        $sessions = ClockSession::query()->where('user_id', $actor->id)->whereDate('local_date', '>=', $from->toDateString())
            ->whereDate('local_date', '<=', $weekStart->addDays(6)->toDateString())->orderBy('clock_in_at')->get();
        $shifts = $this->days->shifts($actor->organisation_id, [$actor->id], $from, $weekStart->addDays(6));
        $waiting = $this->waiting($sessions);
        $photos = app(ClockPhotoLabels::class)->forSessions($sessions, $actor);
        $settings = $this->settings->forDate($actor->organisation_id, $today);
        $rows = collect($this->days->rows($actor->organisation_id, $sessions, $shifts, $waiting))
            ->map(fn (array $r): array => [...$r, ...$this->state($r, $settings, $now), 'photos' => $r['session'] === null ? null : ($photos[$r['session']['publicId']] ?? null)]);
        $week = $rows->filter(fn (array $r): bool => $r['date'] >= $weekStart->toDateString())->values();
        $earliest = $settings === null ? $today->toDateString() : $today->subDays($settings->correctionDays)->toDateString();
        // Only days a correction can still reach (Suresh); older ones are for HR.
        $attention = $rows->filter(fn (array $r): bool => $r['date'] < $weekStart->toDateString() && $r['date'] >= $earliest && $r['needsClockOut'] && ! $r['correctionWaiting'])->values();

        $todayShifts = $shifts->filter(fn (RosterShift $s): bool => $s->starts_at->setTimezone($s->timezone)->toDateString() === $today->toDateString())->values();
        $lastToday = $sessions->filter(fn (ClockSession $s): bool => $s->local_date->toDateString() === $today->toDateString() && $s->status === 'closed')->sortBy('clock_out_at')->last();
        $state = 'out';
        $done = null;
        if ($open !== null && ! $stale) {
            $state = 'in';
        } elseif ($lastToday !== null && $lastToday->clock_out_at !== null) {
            $later = $todayShifts->contains(fn (RosterShift $s): bool => $s->starts_at->greaterThan($lastToday->clock_out_at));
            if (! $later) {
                $state = 'done';
                $worked = AttendanceDays::worked($lastToday, $todayShifts->first());
                $done = 'Done for today: '.AttendanceSupport::time($lastToday->clock_in_at, $lastToday->timezone).' – '
                    .AttendanceSupport::time($lastToday->clock_out_at, $lastToday->timezone).', '.AttendanceSupport::duration($worked ?? 0);
            }
        }

        return [
            'branch' => $branch === null ? null : ['id' => $branch->id, 'name' => $branch->name],
            'timezone' => $zone,
            'serverNow' => $now->toIso8601String(),
            'canPress' => $assigned,
            'refusal' => $assigned ? null : 'Choose a branch you work at in the top bar.',
            'state' => $state,
            'clockedInLabel' => $state === 'in' ? 'Clocked in at '.AttendanceSupport::time($open->clock_in_at, $open->timezone) : null,
            'doneLabel' => $done,
            'undo' => $this->undoOffer($actor, $now),
            'staleLabel' => $stale ? 'Your clock-in on '.AttendanceSupport::day($open->local_date).' has no clock-out. Add your clock-out time below.' : null,
            'todayShift' => $todayShifts->isEmpty() ? null : $todayShifts->map(fn (RosterShift $s): string => (RosterRules::SESSIONS[$s->session_type] ?? 'Other')
                .', '.AttendanceSupport::time($s->starts_at, $s->timezone).' to '.AttendanceSupport::time($s->ends_at, $s->timezone).', '.$s->version->week->branch->name)->implode('; '),
            // S1 (Daniel): the "stay clocked in for your break" line shows only when today's shift has a rostered break.
            'todayHasBreak' => $todayShifts->contains(fn (RosterShift $s): bool => (int) $s->break_minutes > 0),
            'week' => $week->all(),
            'weekLabel' => AttendanceSupport::day($weekStart).' to '.AttendanceSupport::day($weekStart->addDays(6)),
            'attention' => $attention->all(),
            'settingsReady' => $settings !== null,
            'correctionDays' => $settings?->correctionDays,
            'corrections' => $this->corrections(AttendanceCorrection::query()->where('organisation_id', $actor->organisation_id)->where('user_id', $actor->id)
                ->orderByDesc('id')->limit(20)->get(), $actor),
            'overtime' => $this->overtime->my($actor, $rows->all(), $today),
            // HR-16a: the check at the branch the next press goes to (the open session's branch for a clock-out).
            'location' => $this->location->forPerson($actor, $state === 'in' ? (int) $open->branch_id : $branch?->id),
        ];
    }

    /**
     * Undo clock-out (owner, 16 Nov 2026): the person's own latest clock-out, pressed within the last 15 minutes and not
     * yet used by a correction or an overtime request, can be taken back. The server checks everything again on press.
     *
     * @return array{sessionId: string, lockVersion: int, pressedAt: string, until: string}|null
     */
    private function undoOffer(User $actor, CarbonImmutable $now): ?array
    {
        $latest = ClockSession::query()->where('user_id', $actor->id)->orderByDesc('clock_in_at')->orderByDesc('id')->first();
        if ($latest === null || $latest->status !== 'closed' || $latest->clock_out_at === null
            || $latest->clock_out_at->lessThan($now->subMinutes(ClockService::UNDO_MINUTES))) {
            return null;
        }
        $press = DB::table('hr_clock_events')->where('clock_session_id', $latest->id)->where('kind', 'out')->orderByDesc('id')->first();
        if ($press === null || $press->method !== 'button' || (int) $press->recorded_by_user_id !== $actor->id
            || DB::table('hr_attendance_corrections')->where('clock_session_id', $latest->id)->exists()
            || DB::table('hr_overtime_requests')->where('clock_session_id', $latest->id)->exists()
            || ClockService::inSentPayroll($actor, $latest)) { // never offer what the server refuses (Suresh m1)
            return null;
        }

        return ['sessionId' => $latest->public_id, 'lockVersion' => (int) $latest->lock_version,
            'pressedAt' => AttendanceSupport::time($latest->clock_out_at, $latest->timezone),
            'until' => AttendanceSupport::time($latest->clock_out_at->addMinutes(ClockService::UNDO_MINUTES), $latest->timezone)];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function review(User $actor, array $query): array
    {
        $branches = Branch::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)->orderBy('name')->get();
        $requested = filter_var($query['branch'] ?? null, FILTER_VALIDATE_INT);
        $branch = $branches->firstWhere('id', $requested) ?? $branches->firstWhere('id', $this->branches->activeBranch($actor)?->id) ?? $branches->first();
        if ($branch === null) {
            return ['branches' => [], 'branch' => null, 'rows' => [], 'pending' => [], 'staff' => [], 'summary' => '', 'date' => null];
        }
        $now = CarbonImmutable::now('UTC');
        $today = $now->setTimezone($branch->timezone)->startOfDay();
        $date = is_string($query['date'] ?? null) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $query['date']) === 1
            ? (CarbonImmutable::createFromFormat('!Y-m-d', $query['date'], $branch->timezone) ?: $today) : $today;
        if ($date->toDateString() !== ($query['date'] ?? $today->toDateString())) {
            $date = $today; // 2027-02-31 never rolls over into March.
        }
        $shifts = $this->days->shifts($actor->organisation_id, [], $date, $date, $branch->id);
        $sessions = ClockSession::query()->where('organisation_id', $actor->organisation_id)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('branch_id', $branch->id)->whereDate('local_date', $date->toDateString()))
                ->orWhere(fn ($q) => $q->whereIn('user_id', $shifts->pluck('staff_user_id')->unique()->values())->whereDate('local_date', $date->toDateString())))
            ->orderBy('clock_in_at')->get();
        // A split shift across two branches (HR-PLAN 9: two sessions): match against the same people's approved shifts at
        // every branch, so the other half is paired with its own shift instead of showing "Not on the roster", then keep
        // the rows that belong here (this branch's shift, or a session pressed at this branch).
        $ids = array_values(array_unique(array_map('intval', [...$sessions->pluck('user_id')->all(), ...$shifts->pluck('staff_user_id')->all()])));
        $allShifts = $ids === [] ? $shifts : $this->days->shifts($actor->organisation_id, $ids, $date, $date);
        $rows = array_values(array_filter($this->days->rows($actor->organisation_id, $sessions, $allShifts, $this->waiting($sessions)),
            fn (array $r): bool => ($r['shift']['branchId'] ?? null) === $branch->id || ($r['session']['branchId'] ?? null) === $branch->id));
        $people = User::query()->with('roles:id,name')->whereIn('id', collect($rows)->pluck('userId')->unique())->get()->keyBy('id');
        // HR-3b: a manager may ask for overtime on someone's behalf from a closed day on Review (never their own from here).
        $choices = [];
        $taken = $this->overtime->taken($rows);
        foreach (collect($rows)->groupBy('userId') as $userId => $own) {
            $person = $people[$userId] ?? null;
            if ($person !== null && $person->id !== $actor->id) {
                foreach ($this->overtime->choices($person, $own->values()->all(), $today, $taken) as $choice) {
                    $choices[$choice['sessionId']] = $choice;
                }
            }
        }
        // HR-PLAN 10.1: the weekly hours chip on Review too (one pass for everyone on the page).
        $weeks = $this->totals->week($actor->organisation_id, array_values(array_map('intval', $people->keys()->all())), $date);
        // HR-16a: the location result of each press, in plain words (never a position or a distance).
        $locations = $this->location->labels(array_values(array_map('intval', $sessions->pluck('id')->all())));
        $sessionIds = $sessions->pluck('id', 'public_id');
        // HR-PHOTO: other people's photos stay behind Show (needsShow); nothing is opened or recorded until it is pressed.
        $photos = app(ClockPhotoLabels::class)->forSessions($sessions, $actor);
        // Undo clock-out: HR sees on the day that a clock-out was taken back, and when it had been pressed.
        $undone = [];
        foreach (DB::table('hr_clock_events')->whereIn('clock_session_id', $sessions->pluck('id')->all())->where('kind', 'out_undone')->orderBy('id')->get() as $e) {
            $zone = (string) ($sessions->firstWhere('id', (int) $e->clock_session_id)->timezone ?? 'UTC');
            $times = isset($undone[(int) $e->clock_session_id]) ? $undone[(int) $e->clock_session_id].', ' : 'Clock-out undone at ';
            $undone[(int) $e->clock_session_id] = $times.AttendanceSupport::time(CarbonImmutable::parse((string) $e->occurred_at), $zone);
        }
        $settings = $this->settings->forDate($actor->organisation_id, $date);
        $rows = array_map(fn (array $r): array => [...$r, 'person' => (string) (isset($people[$r['userId']]) ? $people[$r['userId']]->name : 'Staff member'),
            'overtimeChoice' => $r['session'] === null ? null : ($choices[$r['session']['publicId']] ?? null), 'week' => $weeks[$r['userId']] ?? null,
            'location' => $r['session'] === null ? null : ($locations[(int) ($sessionIds[$r['session']['publicId']] ?? 0)] ?? null),
            'photos' => $r['session'] === null ? null : ($photos[$r['session']['publicId']] ?? null),
            ...$this->state($r, $settings, $now), 'role' => $this->roleLabel($people[$r['userId']] ?? null),
            'undoneLabel' => $r['session'] === null ? null : ($undone[(int) ($sessionIds[$r['session']['publicId']] ?? 0)] ?? null)], $rows);
        $pending = AttendanceCorrection::query()->where('organisation_id', $actor->organisation_id)->where('status', 'pending')->orderBy('id')->limit(100)->get();
        $flagged = count(array_filter($rows, fn (array $r): bool => $r['flags'] !== []));
        $staffIds = StaffBranchAssignment::query()->where('branch_id', $branch->id)->whereDate('valid_from', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $date->toDateString()))
            ->join('staff_profiles', 'staff_profiles.id', '=', 'staff_branch_assignments.staff_profile_id')->pluck('staff_profiles.user_id');

        return [
            'branches' => $branches->map(fn (Branch $b): array => ['id' => $b->id, 'name' => $b->name])->values()->all(),
            'branch' => ['id' => $branch->id, 'name' => $branch->name],
            'date' => $date->toDateString(),
            'dateLabel' => $date->format('l, j M Y'),
            'prevDate' => $date->subDay()->toDateString(),
            'nextDate' => $date->addDay()->toDateString(),
            'isToday' => $date->toDateString() === $today->toDateString(),
            'settingsReady' => $settings !== null,
            'rows' => $rows,
            'summary' => ($flagged === 1 ? '1 flag' : "{$flagged} flags").' · '.($pending->count() === 1 ? '1 correction waiting' : "{$pending->count()} corrections waiting"),
            'pending' => $this->corrections($pending, $actor),
            'decided' => $this->corrections($this->decidedIn($actor, $query['month'] ?? null), $actor),
            // People of this branch on approved leave that day with no shift and no clock time of their own row.
            'away' => $this->away($actor->organisation_id, $staffIds->diff(collect($rows)->pluck('userId'))->values()->all(), $date),
            'staff' => User::query()->whereIn('id', $staffIds)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name])->values()->all(),
        ];
    }

    /**
     * Where a person is now, for the day's list (owner, 28 Dec 2026): a missing clock-in shows from the grace period on,
     * not only after the shift, and "Time at work" counts while they are still in.
     *
     * @param  array<string, mixed>  $row
     * @return array{state: string, time: string|null}
     */
    private function state(array $row, ?AttendanceSettingsVersion $settings, CarbonImmutable $now): array
    {
        $flags = array_column($row['flags'], 'code');
        $shift = $row['shift'];
        $minutes = fn (int $from): string => AttendanceSupport::duration(max(0, intdiv($now->getTimestamp() - $from, 60)));
        if ($row['session'] !== null) {
            return match (true) {
                $row['session']['status'] === 'closed' => ['state' => 'done', 'time' => $row['worked']],
                $row['needsClockOut'] => ['state' => 'no_clock_out', 'time' => null],
                default => ['state' => 'working', 'time' => $minutes($row['session']['inAt'])],
            };
        }

        return match (true) {
            in_array('on_leave', $flags, true) => ['state' => 'on_leave', 'time' => null],
            $shift === null || $shift['onCall'] => ['state' => 'on_call', 'time' => null],
            $shift['startsAt'] > $now->getTimestamp() => ['state' => 'later', 'time' => null],
            $settings === null || $now->getTimestamp() <= $shift['startsAt'] + $settings->graceMinutes * 60 => ['state' => 'not_yet', 'time' => null],
            default => ['state' => 'no_clock_in', 'time' => $shift['endsAt'] > $now->getTimestamp() ? $minutes($shift['startsAt']).' late' : null],
        };
    }

    private function roleLabel(?User $user): string
    {
        $names = $user?->roles->pluck('name')->all() ?? [];

        return (string) collect(RosterRules::ROLE_LABELS)->first(fn (string $label, string $role): bool => in_array($role, $names, true), '');
    }

    /**
     * @param  array<int, mixed>  $userIds
     * @return list<array{userId: int, person: string, role: string}>
     */
    private function away(int $organisationId, array $userIds, CarbonImmutable $date): array
    {
        return array_values(User::query()->with('roles:id,name')->whereIn('id', $userIds)->where('is_active', true)
            ->whereIn('id', LeaveRequest::query()->select('user_id')->where('organisation_id', $organisationId)->where('status', 'approved')
                ->whereDate('start_date', '<=', $date->toDateString())->whereDate('end_date', '>=', $date->toDateString()))->orderBy('name')->get()
            ->map(fn (User $u): array => ['userId' => (int) $u->id, 'person' => $u->name, 'role' => $this->roleLabel($u)])->all());
    }

    /**
     * Corrections decided or withdrawn, for days in the same month as the decided overtime beside them.
     *
     * @return Collection<int, AttendanceCorrection>
     */
    private function decidedIn(User $actor, mixed $month): Collection
    {
        $today = $this->settings->today($actor->organisation_id);
        $start = is_string($month) && preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $month) === 1
            ? CarbonImmutable::parse($month.'-01', $today->getTimezone()) : $today->startOfMonth();
        $end = $start->addMonth();

        return AttendanceCorrection::query()->where('organisation_id', $actor->organisation_id)->where('status', '<>', 'pending')
            ->where(fn ($q) => $q->whereIn('clock_session_id', ClockSession::query()->select('id')->where('organisation_id', $actor->organisation_id)
                ->whereDate('local_date', '>=', $start->toDateString())->whereDate('local_date', '<', $end->toDateString()))
                ->orWhere(fn ($q) => $q->whereNull('clock_session_id')->where('proposed_in_at', '>=', $start->utc())->where('proposed_in_at', '<', $end->utc())))
            ->orderByDesc('id')->limit(200)->get();
    }

    /** @return array<string, mixed> */
    private function settingsPage(User $actor): array
    {
        $versions = $this->settings->versions($actor->organisation_id);
        $today = $this->settings->today($actor->organisation_id);
        $current = $this->settings->forDate($actor->organisation_id, $today);
        $creators = User::query()->whereIn('id', $versions->map(fn (AttendanceSettingsVersion $v): int => $v->createdByUserId)->unique()->values())->pluck('name', 'id');

        return [
            'today' => $today->toDateString(),
            'current' => $current === null ? null : ['graceMinutes' => $current->graceMinutes, 'forgottenWindowMinutes' => $current->forgottenWindowMinutes,
                'correctionDays' => $current->correctionDays, 'effectiveFrom' => AttendanceSupport::day(CarbonImmutable::parse($current->effectiveFrom))],
            'suggested' => ['graceMinutes' => AttendanceSettingsService::SUGGESTED['grace_minutes'], 'forgottenWindowMinutes' => AttendanceSettingsService::SUGGESTED['forgotten_window_minutes'],
                'correctionDays' => AttendanceSettingsService::SUGGESTED['correction_days']],
            'history' => $versions->take(10)->map(fn (AttendanceSettingsVersion $v): array => ['id' => $v->id, 'effectiveFrom' => AttendanceSupport::day(CarbonImmutable::parse($v->effectiveFrom)),
                'summary' => "Grace {$v->graceMinutes} min · forgotten clock-out after {$v->forgottenWindowMinutes} min · corrections up to {$v->correctionDays} days back",
                'by' => (string) ($creators[$v->createdByUserId] ?? 'Staff member')])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, ClockSession>  $sessions
     * @return array<int, true>
     */
    private function waiting(Collection $sessions): array
    {
        $out = [];
        foreach (AttendanceCorrection::query()->whereIn('clock_session_id', $sessions->pluck('id'))->where('status', 'pending')->pluck('clock_session_id') as $id) {
            $out[(int) $id] = true;
        }

        return $out;
    }

    /**
     * @param  Collection<int, AttendanceCorrection>  $corrections
     * @return array<int, array<string, mixed>>
     */
    private function corrections(Collection $corrections, User $actor): array
    {
        $sessions = ClockSession::query()->whereIn('id', $corrections->pluck('clock_session_id')->filter())->get()->keyBy('id');
        $branches = Branch::query()->whereIn('id', $corrections->pluck('branch_id')->unique())->get()->keyBy('id');
        $names = User::query()->whereIn('id', $corrections->pluck('user_id')->merge($corrections->pluck('proposed_by_user_id'))->unique())->pluck('name', 'id');
        $statuses = ['pending' => 'Correction waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Withdrawn'];
        $dayOf = function (AttendanceCorrection $c) use ($sessions, $branches): mixed {
            $session = $c->clock_session_id === null ? null : $sessions[$c->clock_session_id] ?? null;

            return $session !== null ? $session->local_date : $c->proposed_in_at?->setTimezone($branches[$c->branch_id]->timezone ?? 'UTC')->startOfDay();
        };
        // G2b: an hourly person's correction in a month whose payroll is already locked is paid only on an adjustment run.
        $lockedMonths = app(LateAfterLock::class)->lockedMonths($actor->organisation_id, $corrections
            ->filter(fn (AttendanceCorrection $c): bool => $c->status === 'pending' && $actor->can(ClockPermissions::REVIEW) && $dayOf($c) !== null)
            ->mapWithKeys(fn (AttendanceCorrection $c): array => [(int) $c->id => ['userId' => (int) $c->user_id, 'date' => CarbonImmutable::parse($dayOf($c))->toDateString()]])->all(), 'hourly');

        return $corrections->map(function (AttendanceCorrection $c) use ($sessions, $branches, $names, $statuses, $actor, $dayOf, $lockedMonths): array {
            $zone = $branches[$c->branch_id]->timezone ?? 'UTC';
            $session = $c->clock_session_id === null ? null : $sessions[$c->clock_session_id] ?? null;
            $day = $dayOf($c);
            $new = match ($c->kind) {
                'change_in' => AttendanceSupport::time($c->proposed_in_at, $zone),
                'set_out' => AttendanceSupport::time($c->proposed_out_at, $zone),
                default => AttendanceSupport::time($c->proposed_in_at, $zone).' – '.AttendanceSupport::time($c->proposed_out_at, $zone),
            };
            $recorded = match ($c->kind) {
                'change_in' => AttendanceSupport::time($session?->clock_in_at, $zone),
                'set_out' => AttendanceSupport::time($session?->clock_out_at, $zone),
                default => null,
            };

            return [
                'publicId' => $c->public_id,
                'person' => (string) ($names[$c->user_id] ?? 'Staff member'),
                'userId' => (int) $c->user_id,
                'sessionId' => $session?->public_id,
                'date' => $day === null ? null : CarbonImmutable::parse($day)->toDateString(),
                'dayLabel' => $day === null ? '' : AttendanceSupport::day($day),
                'branch' => $branches[$c->branch_id]->name ?? '',
                'kind' => $c->kind,
                'kindLabel' => CorrectionService::KINDS[$c->kind] ?? $c->kind,
                'compare' => $c->status === 'pending' ? 'Recorded: '.($recorded ?? 'none').' · New: '.$new : 'New: '.$new,
                'reason' => CorrectionService::REASONS[$c->reason_code] ?? $c->reason_code,
                'note' => $c->note_encrypted,
                'status' => $c->status,
                'statusLabel' => $statuses[$c->status] ?? $c->status,
                'onBehalf' => $c->proposed_by_user_id !== $c->user_id,
                'proposedBy' => (string) ($names[$c->proposed_by_user_id] ?? 'Staff member'),
                'canDecide' => $c->status === 'pending' && $actor->can(ClockPermissions::REVIEW) && $c->user_id !== $actor->id && ($c->proposed_by_user_id !== $actor->id || $actor->hasRole('hr_manager')),
                'canCancel' => $c->status === 'pending' && $c->proposed_by_user_id === $actor->id,
                'lockVersion' => $c->lock_version,
                // When the correction was sent (ISO, UTC), so the HR space can show how long the oldest has waited.
                'sentAt' => CarbonImmutable::parse($c->created_at)->utc()->toIso8601String(),
                'lockedMonth' => $lockedMonths[(int) $c->id] ?? null,
            ];
        })->values()->all();
    }
}
