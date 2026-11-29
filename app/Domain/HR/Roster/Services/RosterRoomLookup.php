<?php

namespace App\Domain\HR\Roster\Services;

use App\Domain\HR\Leave\Services\LeaveCalendar;
use App\Domain\HR\Roster\Models\RosterShift;
use App\Domain\HR\Roster\Models\RosterVersion;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Queue\Models\BranchRoom;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Room from the roster (owner, via B.E.R.N.I.S.S, 18 Nov 2026): the one thing Queue may ask HR about a doctor's day.
 * Queue never reads hr_ tables; it calls this and gets a consultation room id and when that shift started, or null.
 *
 * Rules:
 * - Only the currently approved version of a week counts; drafts, weeks waiting for approval and superseded versions never do.
 * - The doctor's shifts at this branch on the branch-local day of `$at`, skipping any shift that overlaps approved leave.
 * - The shift covering `$at` wins (the later start if two overlap); with none covering it, today's nearest shift by time,
 *   and on a tie the one still to come (Suresh, c), so a doctor between two shifts gets the room they are about to use.
 * - Only that shift's room is returned, and only an active consultation room of the same organisation and branch. A
 *   shift with no room, or another kind of room, returns null, so Queue keeps today's manual pick.
 *
 * Read-only: no lock, no write, no audit. `shiftStartedAt` lets Queue decide whether a hand choice made before the current
 * shift started is overridden (the second shift's room takes over when it starts).
 */
final class RosterRoomLookup
{
    public function __construct(private readonly LeaveCalendar $leave) {}

    /** @return array{roomId: int, shiftStartedAt: CarbonImmutable}|null */
    public function roomFor(int $doctorUserId, Branch $branch, CarbonInterface $at): ?array
    {
        return $this->roomsFor([$doctorUserId], $branch, $at)[$doctorUserId] ?? null;
    }

    /**
     * The same rule as roomFor, for several doctors in a fixed number of queries (shifts, leave and rooms are each read
     * once for all of them). roomFor is this method with one doctor, so the two can never disagree; Call In and the
     * Registration board both end up here.
     *
     * @param  list<int>  $doctorUserIds
     * @return array<int, array{roomId: int, shiftStartedAt: CarbonImmutable}|null> one entry per doctor id given
     */
    public function roomsFor(array $doctorUserIds, Branch $branch, CarbonInterface $at): array
    {
        $ids = array_values(array_unique(array_map('intval', $doctorUserIds)));
        $result = array_fill_keys($ids, null);
        if ($ids === []) {
            return $result;
        }
        $at = CarbonImmutable::instance($at)->utc();
        $local = $at->setTimezone($branch->timezone);
        $dayStart = $local->startOfDay()->utc();
        $dayEnd = $local->startOfDay()->addDay()->utc();

        $byDoctor = RosterShift::query()
            ->where('organisation_id', $branch->organisation_id)
            ->where('branch_id', $branch->id)
            ->whereIn('staff_user_id', $ids)
            ->whereIn('roster_version_id', RosterVersion::query()->select('id')
                ->where('organisation_id', $branch->organisation_id)->where('branch_id', $branch->id)->where('status', 'approved'))
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $dayStart)
            // HR-20 (owner, 18 Nov 2026): an on-call doctor gets no consultation room from the roster.
            ->where('session_type', '<>', RosterRules::ON_CALL)
            ->orderBy('starts_at')->orderBy('id')
            ->get(['id', 'staff_user_id', 'starts_at', 'ends_at', 'branch_room_id'])
            ->groupBy('staff_user_id');
        if ($byDoctor->isEmpty()) {
            return $result;
        }

        // Leave over the whole span of every shift found, so an overnight shift that began yesterday is checked against
        // yesterday's leave too (Suresh, m1). One query for all doctors; each doctor then uses only their own requests,
        // and a request counts only when it overlaps one of that doctor's shifts, so the wider window changes nothing.
        $all = $byDoctor->flatten(1);
        $leaveAll = $this->leave->overlapping(
            array_values($byDoctor->keys()->map(fn ($id): int => (int) $id)->all()),
            CarbonImmutable::instance($all->min('starts_at'))->utc(),
            CarbonImmutable::instance($all->max('ends_at'))->utc(),
        );
        $chosen = [];
        foreach ($byDoctor as $doctorId => $shifts) {
            $leave = $leaveAll->where('user_id', (int) $doctorId);
            if ($leave->isNotEmpty()) {
                $slots = $leave->map(fn ($request) => $this->leave->utcSlots($request, $this->leaveZone($request->branch_id, $branch)));
                $shifts = $shifts->reject(fn (RosterShift $s): bool => $slots->contains(
                    fn (array $slot): bool => $slot[0]->lessThan($s->ends_at) && $slot[1]->greaterThan($s->starts_at),
                ))->values();
            }

            $covering = $shifts->filter(fn (RosterShift $s): bool => $s->starts_at->lessThanOrEqualTo($at) && $s->ends_at->greaterThan($at))->last();
            $shift = $covering ?? $shifts->sortBy([
                fn (RosterShift $a, RosterShift $b): int => $this->distance($a, $at) <=> $this->distance($b, $at),
                fn (RosterShift $a, RosterShift $b): int => $b->starts_at->getTimestamp() <=> $a->starts_at->getTimestamp(),
            ])->first();

            if ($shift !== null && $shift->branch_room_id !== null) {
                $chosen[(int) $doctorId] = $shift;
            }
        }
        if ($chosen === []) {
            return $result;
        }

        $valid = BranchRoom::query()->whereIn('id', collect($chosen)->map(fn (RosterShift $s): int => (int) $s->branch_room_id)->unique()->all())
            ->where('organisation_id', $branch->organisation_id)->where('branch_id', $branch->id)
            ->where('kind', BranchRoom::KIND_CONSULTATION)->where('is_active', true)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        foreach ($chosen as $doctorId => $shift) {
            if (in_array((int) $shift->branch_room_id, $valid, true)) {
                $result[$doctorId] = ['roomId' => (int) $shift->branch_room_id, 'shiftStartedAt' => $shift->starts_at->utc()];
            }
        }

        return $result;
    }

    private function distance(RosterShift $s, CarbonImmutable $at): int
    {
        return min(abs($s->starts_at->getTimestamp() - $at->getTimestamp()), abs($s->ends_at->getTimestamp() - $at->getTimestamp()));
    }

    private function leaveZone(int $leaveBranchId, Branch $branch): string
    {
        return $leaveBranchId === $branch->id ? $branch->timezone : (string) (Branch::query()->whereKey($leaveBranchId)->value('timezone') ?? 'UTC');
    }
}
