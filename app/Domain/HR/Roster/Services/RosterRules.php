<?php

namespace App\Domain\HR\Roster\Services;

use App\Domain\HR\Leave\Services\LeaveCalendar;
use App\Domain\HR\Roster\Models\RosterShift;
use App\Domain\HR\Roster\Models\RosterVersion;
use App\Domain\Identity\Models\StaffBranchAssignment;
use App\Domain\Identity\Models\StaffProfile;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Queue\Models\BranchRoom;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * HR-1 shift rules (B.E.R.N.I.S.S for the owner, 2026-11-05). A shift is a planned interval [start, end) in UTC with
 * the branch time zone recorded. Refused: a person who is not an active staff account, a branch-local date the shift
 * touches without an effective assignment to that branch, and an overlap with the same person's shifts in the same
 * draft or in any approved week at any branch. Warnings only: overlap with another week's open draft, a shared
 * proposed room and minimum staffing shortfalls. Read-only: nothing here writes.
 */
final class RosterRules
{
    public const SESSIONS = ['morning' => 'Morning', 'afternoon' => 'Afternoon', 'evening' => 'Evening', 'night' => 'Night', 'full_day' => 'Full day', 'other' => 'Other',
        'on_call' => 'On call'];

    /**
     * HR-20 (owner, 18 Nov 2026): an on-call shift is availability, not clinic hours. It is left out of weekly hours, the
     * weekly limit, days in a row and daily rest, minimum staffing and cover gaps, Late, Left early and No clock-in, rostered
     * minutes, the doctor's room and locum pay; it counts in fair rotation and stays a shift for overlaps and leave.
     */
    public const ON_CALL = 'on_call';

    /** HR-22c (owner, 24 Nov 2026): the stations a CA, CA Supervisor or Medical Assistant may work at on a shift. */
    public const STATIONS = ['registration' => 'Registration', 'ma' => 'Medical Assistant (MA) desk', 'dispensary' => 'Dispensary', 'treatment' => 'Treatment'];

    /** HR-22e: the short tag for a station in the month planner's compact cells. */
    public const STATION_SHORT = ['registration' => 'Reg', 'ma' => 'MA', 'dispensary' => 'Disp', 'treatment' => 'Treat'];

    /** Who takes a station; doctors get a room only. */
    public const STATION_ROLES = ['ca', 'ca_supervisor', 'medical_assistant'];

    /**
     * Clinic sessions, for minimum staffing: every session except on call.
     *
     * @return array<string, string>
     */
    public static function clinicSessions(): array
    {
        return array_diff_key(self::SESSIONS, [self::ON_CALL => true]);
    }

    /** Whether this person takes a station on their shifts (HR-22c). */
    public static function takesStation(User $person): bool
    {
        return $person->hasAnyRole(self::STATION_ROLES);
    }

    /** HR-22c: refuse a station for anyone who is not a CA, CA Supervisor or Medical Assistant (PostgreSQL agrees). */
    public function assertStationAllowed(User $person, ?string $station, string $field = 'station'): void
    {
        if ($station !== null && ! self::takesStation($person)) {
            throw ValidationException::withMessages([$field => $field === 'station'
                ? 'Only a CA, CA Supervisor or Medical Assistant takes a station. Doctors get a room.'
                : "{$person->name} no longer takes a station. Remove the station from their shift, then approve."]);
        }
    }

    public static function isOnCall(?string $sessionType): bool
    {
        return $sessionType === self::ON_CALL;
    }

    /**
     * Whether a shift counts as a night for fair rotation: a Night session, or an on-call shift that crosses midnight,
     * starts at 20:00 or later, or starts before 06:00, branch-local (owner, 18 Nov 2026; the before-06:00 part approved by
     * B.E.R.N.I.S.S for the owner the same day).
     */
    public static function countsAsNight(string $sessionType, CarbonImmutable $localStart, CarbonImmutable $localEnd): bool
    {
        if ($sessionType === 'night') {
            return true;
        }

        return $sessionType === self::ON_CALL
            && ($localStart->hour >= 20 || $localStart->hour < 6 || $localEnd->toDateString() !== $localStart->toDateString() && ! $localEnd->isStartOfDay());
    }

    /**
     * Roles counted for minimum staffing (B.E.R.N.I.S.S for the owner, 2026-11-05). MA-1a (owner decision 23 Nov 2026,
     * MA-ROLE-DESIGN question 8): the Medical Assistant has a line of its own and never counts towards the CA minimum.
     */
    public const STAFFING_ROLES = ['resident_doctor' => ['Resident Doctor', 'Resident Doctors'], 'ca' => ['CA', 'CAs'], 'ca_supervisor' => ['CA Supervisor', 'CA Supervisors'],
        'medical_assistant' => ['Medical Assistant', 'Medical Assistants']];

    public const ROLE_LABELS = ['director' => 'Director', 'resident_doctor' => 'Resident Doctor', 'ca' => 'CA', 'ca_supervisor' => 'CA Supervisor',
        'panel_officer' => 'Panel Officer', 'finance_officer' => 'Finance Officer', 'administrator' => 'Administrator',
        'business_development' => 'Business Development', 'marketing' => 'Marketing', 'hr_manager' => 'HR Manager', 'technical_admin' => 'Technical Admin',
        'branch_manager' => 'Branch Manager', 'account_assistant' => 'Account Assistant', 'store_admin' => 'Store Admin',
        'medical_assistant' => 'Medical Assistant'];

    public const MAX_SHIFT_MINUTES = 16 * 60;

    public const MAX_BREAK_MINUTES = 180;

    /** The Monday (branch-local) of the week holding $date, or a validation error. */
    public function weekStart(Branch $branch, mixed $date, string $field = 'week'): CarbonImmutable
    {
        $day = $this->localDate($branch, $date, $field);

        return $day->subDays($day->dayOfWeekIso - 1);
    }

    public function localDate(Branch $branch, mixed $value, string $field): CarbonImmutable
    {
        $date = is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $value, $branch->timezone) : false;
        if (! $date || $date->format('Y-m-d') !== $value || $date->year < 2000 || $date->year > 2100) {
            throw ValidationException::withMessages([$field => 'Choose a valid date.']);
        }

        return $date;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{starts_at: CarbonImmutable, ends_at: CarbonImmutable, break_minutes: int, session_type: string, branch_room_id: int|null, station: string|null, staff_user_id: int}
     */
    public function parse(Branch $branch, CarbonImmutable $weekStart, array $input): array
    {
        $errors = [];
        $staff = filter_var($input['staff_user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($staff === false) {
            $errors['staff_user_id'] = 'Choose a staff member.';
        }
        $date = null;
        try {
            $date = $this->localDate($branch, $input['date'] ?? null, 'date');
            if ($date->lessThan($weekStart) || $date->greaterThan($weekStart->addDays(6))) {
                $errors['date'] = 'Choose a date in this week ('.$this->dayLabel($weekStart).' to '.$this->dayLabel($weekStart->addDays(6)).').';
            }
        } catch (ValidationException) {
            $errors['date'] = 'Choose a valid date.';
        }
        $start = $this->time($input['start_time'] ?? null);
        $end = $this->time($input['end_time'] ?? null);
        if ($start === null) {
            $errors['start_time'] = 'Enter a start time, for example 08:00.';
        }
        if ($end === null) {
            $errors['end_time'] = 'Enter an end time, for example 14:00.';
        }
        $break = $input['break_minutes'] ?? 0;
        $break = $break === '' ? 0 : filter_var($break, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_BREAK_MINUTES]]);
        if ($break === false) {
            $errors['break_minutes'] = 'Enter a break from 0 to 180 minutes.';
        }
        $session = $input['session_type'] ?? null;
        if (! is_string($session) || ! array_key_exists($session, self::SESSIONS)) {
            $errors['session_type'] = 'Choose a session.';
        }
        $room = $input['branch_room_id'] ?? null;
        $room = $room === null || $room === '' ? null : filter_var($room, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($room === false) {
            $errors['branch_room_id'] = 'Choose a room at this branch.';
        }
        $station = $input['station'] ?? null;
        $station = $station === '' ? null : $station;
        if ($station !== null && (! is_string($station) || ! array_key_exists($station, self::STATIONS))) {
            $errors['station'] = 'Choose Registration, MA, Dispensary or Treatment.';
        } elseif ($station !== null && $session === self::ON_CALL) {
            $errors['station'] = 'An on-call shift has no station.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        /** @var CarbonImmutable $date */
        /** @var array{int, int} $start */
        /** @var array{int, int} $end */
        $startsAt = $date->setTime($start[0], $start[1]);
        $endsAt = $date->setTime($end[0], $end[1]);
        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            $endsAt = $endsAt->addDay(); // An end at or before the start ends the next day.
        }
        $minutes = (int) $startsAt->diffInMinutes($endsAt, true);
        if ($minutes > self::MAX_SHIFT_MINUTES) {
            throw ValidationException::withMessages(['end_time' => 'The shift is longer than 16 hours.']);
        }
        if ((int) $break >= $minutes) {
            throw ValidationException::withMessages(['break_minutes' => 'The break must be shorter than the shift.']);
        }
        if ($room !== null && ! BranchRoom::query()->whereKey($room)->where('organisation_id', $branch->organisation_id)->where('branch_id', $branch->id)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['branch_room_id' => 'Choose a room at this branch.']);
        }

        return ['starts_at' => $startsAt->utc(), 'ends_at' => $endsAt->utc(), 'break_minutes' => (int) $break, 'session_type' => (string) $session,
            'branch_room_id' => $room === null ? null : (int) $room, 'station' => is_string($station) ? $station : null, 'staff_user_id' => (int) $staff];
    }

    /** @return array{int, int}|null */
    private function time(mixed $value): ?array
    {
        if (! is_string($value) || preg_match('/\A([01]\d|2[0-3]):([0-5]\d)\z/', $value, $m) !== 1) {
            return null;
        }

        return [(int) $m[1], (int) $m[2]];
    }

    /** The staff member may be rostered: an active human staff account of this organisation. */
    public function assertRosterable(User $subject, Branch $branch, string $field = 'staff_user_id'): void
    {
        if ($subject->organisation_id !== $branch->organisation_id || ! $subject->is_active || $subject->hasRole('queue_display')
            || ! StaffProfile::query()->where('user_id', $subject->id)->exists()) {
            throw ValidationException::withMessages([$field => 'Choose an active staff member.']);
        }
    }

    /** Every branch-local date the shift touches needs an effective assignment of the person to the branch. */
    public function assertAssigned(User $subject, Branch $branch, CarbonImmutable $startsAt, CarbonImmutable $endsAt, string $field = 'staff_user_id'): void
    {
        // Lock the profile and its assignments (the order BranchAssignmentService uses), so an assignment change
        // cannot commit between this check and the roster write.
        $profileId = StaffProfile::query()->where('user_id', $subject->id)->lockForUpdate()->value('id');
        $assignments = $profileId === null ? collect() : StaffBranchAssignment::query()->where('staff_profile_id', $profileId)->orderBy('id')->lockForUpdate()->get()
            ->filter(fn (StaffBranchAssignment $a): bool => $a->branch_id === $branch->id);
        foreach ($this->touchedDates($branch, $startsAt, $endsAt) as $date) {
            $covered = $assignments->contains(fn (StaffBranchAssignment $a): bool => $a->valid_from->toDateString() <= $date
                && ($a->valid_until === null || $a->valid_until->toDateString() >= $date));
            if (! $covered) {
                $label = $this->dayLabel(CarbonImmutable::createFromFormat('!Y-m-d', $date, $branch->timezone) ?: $startsAt);
                throw ValidationException::withMessages([$field => "{$subject->name} is not assigned to {$branch->name} on {$label}."]);
            }
        }
    }

    /** @return list<string> Branch-local dates (Y-m-d) from the start up to the last minute before the end. */
    public function touchedDates(Branch $branch, CarbonImmutable $startsAt, CarbonImmutable $endsAt): array
    {
        $first = $startsAt->setTimezone($branch->timezone)->startOfDay();
        $last = $endsAt->subSecond()->setTimezone($branch->timezone)->startOfDay();
        $dates = [];
        for ($d = $first; $d->lessThanOrEqualTo($last); $d = $d->addDay()) {
            $dates[] = $d->toDateString();
        }

        return $dates;
    }

    /**
     * The same person's shifts that block this one: in the same version, and in the approved version of every other
     * roster week (any branch). The approved version of this version's own week is being replaced, so it does not count.
     *
     * @return Collection<int, RosterShift>
     */
    public function blockingOverlaps(RosterVersion $version, int $subjectId, CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?int $exceptShiftId = null): Collection
    {
        return RosterShift::query()->with(['version.week.branch'])
            ->where('organisation_id', $version->organisation_id)->where('staff_user_id', $subjectId)
            ->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)
            ->when($exceptShiftId !== null, fn ($q) => $q->whereKeyNot($exceptShiftId))
            ->where(fn ($q) => $q->where('roster_version_id', $version->id)
                ->orWhereIn('roster_version_id', RosterVersion::query()->select('id')->where('organisation_id', $version->organisation_id)
                    ->where('status', 'approved')->where('roster_week_id', '<>', $version->roster_week_id)))
            ->orderBy('starts_at')->get();
    }

    /**
     * Shifts of the same person in other weeks' open (draft or sent) versions: they may still change, so warn only.
     *
     * @return Collection<int, RosterShift>
     */
    public function draftOverlaps(RosterVersion $version, int $subjectId, CarbonImmutable $startsAt, CarbonImmutable $endsAt): Collection
    {
        return RosterShift::query()->with(['version.week.branch'])
            ->where('organisation_id', $version->organisation_id)->where('staff_user_id', $subjectId)
            ->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)
            ->whereIn('roster_version_id', RosterVersion::query()->select('id')->where('organisation_id', $version->organisation_id)
                ->whereIn('status', ['draft', 'submitted'])->where('roster_week_id', '<>', $version->roster_week_id))
            ->orderBy('starts_at')->get();
    }

    public function overlapMessage(User $subject, RosterShift $other): string
    {
        $branch = $other->version->week->branch;
        $start = $other->starts_at->setTimezone($branch->timezone);
        $end = $other->ends_at->setTimezone($branch->timezone);

        return "{$subject->name} already has a shift from {$this->timeLabel($start)} to {$this->timeLabel($end)} at {$branch->name} on {$this->dayLabel($start)}.";
    }

    /** Full validation of one shift in a draft; throws on the first refusal. */
    public function assertShiftAllowed(RosterVersion $version, Branch $branch, User $subject, CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?int $exceptShiftId = null, string $field = 'staff_user_id'): void
    {
        $this->assertRosterable($subject, $branch, $field);
        $this->assertAssigned($subject, $branch, $startsAt, $endsAt, $field);
        $overlap = $this->blockingOverlaps($version, $subject->id, $startsAt, $endsAt, $exceptShiftId)->first();
        if ($overlap !== null) {
            throw ValidationException::withMessages([$field => $this->overlapMessage($subject, $overlap)]);
        }
    }

    /**
     * HR-2a: a new shift, or a change of person or time, on a day of approved leave is refused. Shifts that already
     * exist only warn on the planner, so approving a week or editing a room never fails because of leave.
     */
    public function assertNotOnApprovedLeave(Branch $branch, User $subject, CarbonImmutable $startsAt, CarbonImmutable $endsAt, string $field = 'staff_user_id'): void
    {
        $leave = app(LeaveCalendar::class)->overlapping([$subject->id], $startsAt, $endsAt)->first();
        if ($leave !== null) {
            $day = $leave->start_date->toDateString() > $startsAt->setTimezone($branch->timezone)->toDateString()
                ? CarbonImmutable::parse($leave->start_date->toDateString()) : $startsAt->setTimezone($branch->timezone);
            throw ValidationException::withMessages([$field => "{$subject->name} is on approved leave on {$this->dayLabel($day)}."]);
        }
    }

    /**
     * Why this person may not decide the week, or null. The HR Manager may decide what they sent (owner, 28 Dec 2026), but
     * never a week with their own shift: that goes to the Director. Anyone else never decides a week they sent. PostgreSQL
     * holds the same rule for a week the decider sent.
     */
    public function decideRefusal(User $actor, RosterVersion $version, string $verb = 'approve'): ?string
    {
        if ($actor->hasRole('hr_manager')) {
            return $version->shifts()->where('staff_user_id', $actor->id)->exists() ? "Your own shift is in this week, so the Director must {$verb} it." : null;
        }

        return ($version->submitted_by_user_id ?? $actor->id) === $actor->id ? "You sent this week for approval. Someone else must {$verb} it." : null;
    }

    public function dayLabel(CarbonImmutable $date): string
    {
        return $date->format('j M Y');
    }

    public function shortDayLabel(CarbonImmutable $date): string
    {
        return $date->format('D j M');
    }

    public function timeLabel(CarbonImmutable $time): string
    {
        return $time->format('g:i A');
    }
}
