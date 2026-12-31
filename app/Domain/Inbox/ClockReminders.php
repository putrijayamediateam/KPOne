<?php

namespace App\Domain\Inbox;

use App\Domain\HR\Attendance\Models\AttendanceCorrection;
use App\Domain\HR\Attendance\Models\ClockSession;
use App\Domain\HR\Attendance\Services\AttendanceDays;
use App\Domain\HR\Attendance\Services\AttendanceSettingsService;
use App\Domain\HR\Attendance\Services\AttendanceSupport;
use App\Domain\HR\Leave\Models\LeaveRequest;
use App\Domain\HR\Roster\Models\RosterShift;
use App\Domain\HR\Roster\Services\RosterRules;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Who should have clocked in or out and has not (Inbox, owner 29 Dec 2026). Read only, from approved rosters, clock
 * sessions and approved leave; on-call shifts never remind anyone (HR-20).
 */
final class ClockReminders
{
    /** Owner, 29 Dec 2026: the reminder starts 5 minutes before the shift. */
    public const MINUTES_BEFORE = 5;

    /** A missing clock-out is still shown this many days later. */
    public const LOOK_BACK_DAYS = 7;

    public function __construct(private AttendanceDays $days, private AttendanceSettingsService $settings) {}

    /** The shift this person should clock in for now: from 5 minutes before it starts until it ends. */
    public function toClockIn(User $actor, CarbonImmutable $now): ?RosterShift
    {
        return $this->notClockedIn((int) $actor->organisation_id, [(int) $actor->id], $now, -self::MINUTES_BEFORE)->first();
    }

    /**
     * For HR: people whose shift started longer ago than the grace period and who have not clocked in.
     *
     * @return Collection<int, RosterShift> one per person
     */
    public function lateStarters(int $organisationId, CarbonImmutable $now): Collection
    {
        $settings = $this->settings->forDate($organisationId, $this->settings->today($organisationId));

        return $this->notClockedIn($organisationId, [], $now, $settings === null ? self::MINUTES_BEFORE : max(1, $settings->graceMinutes))
            ->unique('staff_user_id')->values();
    }

    /**
     * The person's sessions without a clock-out, by the same rule as My attendance, without those already sent for correction.
     *
     * @return list<array<string, mixed>> rows of {@see AttendanceDays::rows()}
     */
    public function missingClockOuts(User $actor): array
    {
        $today = $this->settings->today((int) $actor->organisation_id);
        $sessions = ClockSession::query()->where('user_id', $actor->id)->whereDate('local_date', '>=', $today->subDays(self::LOOK_BACK_DAYS)->toDateString())->orderBy('clock_in_at')->get();
        if ($sessions->whereNull('clock_out_at')->isEmpty()) {
            return [];
        }
        $waiting = array_fill_keys(AttendanceCorrection::query()->where('user_id', $actor->id)->where('status', 'pending')->whereNotNull('clock_session_id')->pluck('clock_session_id')
            ->map(fn ($id): int => (int) $id)->all(), true);
        $shifts = $this->days->shifts((int) $actor->organisation_id, [(int) $actor->id], $today->subDays(self::LOOK_BACK_DAYS), $today);

        return array_values(array_filter($this->days->rows((int) $actor->organisation_id, $sessions, $shifts, $waiting),
            fn (array $row): bool => $row['needsClockOut'] && ! $row['correctionWaiting']));
    }

    /**
     * @param  list<int>  $userIds  empty: everyone
     * @return Collection<int, RosterShift>
     */
    private function notClockedIn(int $organisationId, array $userIds, CarbonImmutable $now, int $minutesAfterStart): Collection
    {
        $today = $this->settings->today($organisationId);
        $shifts = $this->days->shifts($organisationId, $userIds, $today->subDay(), $today->addDay())
            ->filter(fn (RosterShift $s): bool => ! RosterRules::isOnCall($s->session_type)
                && $now->greaterThanOrEqualTo($s->starts_at->addMinutes($minutesAfterStart)) && $now->lessThan($s->ends_at))->values();
        if ($shifts->isEmpty()) {
            return $shifts;
        }
        $people = $shifts->pluck('staff_user_id')->unique()->values()->all();
        $active = User::query()->whereIn('id', $people)->where('is_active', true)->pluck('id')->all();
        $sessions = ClockSession::query()->whereIn('user_id', $people)->where('clock_in_at', '>=', $now->subDay())->get()->groupBy('user_id');
        $leave = LeaveRequest::query()->whereIn('user_id', $people)->where('status', 'approved')
            ->whereDate('start_date', '<=', $today->addDay()->toDateString())->whereDate('end_date', '>=', $today->subDay()->toDateString())->get()->groupBy('user_id');

        return $shifts->filter(function (RosterShift $s) use ($active, $sessions, $leave, $now): bool {
            // Leave slots are branch-local wall-clock times (LeaveCalendar), so compare them with the shift's local times.
            $local = max($s->starts_at, $now)->setTimezone($s->timezone)->format('Y-m-d H:i:s');

            return in_array($s->staff_user_id, $active, true)
                && ! ($sessions->get($s->staff_user_id) ?? collect())->contains(fn (ClockSession $c): bool => $c->clock_out_at === null
                    ? $c->status === 'open' && $c->clock_in_at->greaterThan($now->subHours(AttendanceSupport::MAX_SESSION_HOURS))
                    : $c->clock_out_at->greaterThan($s->starts_at))
                && ! ($leave->get($s->staff_user_id) ?? collect())->contains(fn (LeaveRequest $l): bool => $l->slot_start->format('Y-m-d H:i:s') <= $local && $l->slot_end->format('Y-m-d H:i:s') > $local);
        })->values();
    }
}
