<?php

namespace App\Domain\Visit\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Shared\Services\InvoiceSalesProjection;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Clinic operation rebuild (owner, 21 Dec 2026: the Registration board exactly as the prototype): the board's five tiles
 * for the active branch's local day. Read only; counts and averages, never a patient. Sales so far today shows only for
 * an account that already sees bills at this branch (`billing.view.branch`); anyone else gets null and no tile.
 */
final class RegistrationBoardStats
{
    public function __construct(private BranchAccessService $branches) {}

    /** @return array{visitsToday: int, waitingNow: int, averageWaitMinutes: int|null, notReady: int, salesTodaySen: int|null} */
    public function for(User $actor): array
    {
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);
        $now = CarbonImmutable::now($branch->timezone);
        $from = $now->startOfDay()->utc();
        $to = $now->endOfDay()->utc();

        $visits = Visit::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->whereBetween('registered_at', [$from, $to])
            ->where('status', '<>', Visit::STATUS_CANCELLED)
            ->count();

        $entries = QueueEntry::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->whereDate('operational_date', $now->toDateString());
        $waiting = (clone $entries)->where('status', QueueEntry::STATUS_WAITING)->count();
        // The time from joining the queue to the doctor's call, for today's called patients only.
        $average = (clone $entries)->whereNotNull('called_at')
            ->value(DB::raw('ROUND(AVG(EXTRACT(EPOCH FROM (called_at - queued_at)) / 60))'));
        $notReady = DB::table('queue_call_holds')
            ->join('queue_entries', 'queue_entries.id', '=', 'queue_call_holds.queue_entry_id')
            ->where('queue_call_holds.organisation_id', $actor->organisation_id)
            ->where('queue_call_holds.branch_id', $branch->id)
            ->where('queue_call_holds.state', 'active')
            ->where('queue_entries.status', QueueEntry::STATUS_WAITING)
            ->count();

        return [
            'visitsToday' => $visits,
            'waitingNow' => $waiting,
            'averageWaitMinutes' => $average === null ? null : max(0, (int) $average),
            'notReady' => $notReady,
            'salesTodaySen' => $actor->can('billing.view.branch')
                ? InvoiceSalesProjection::netSales($actor->organisation_id, [$branch->id => ['start' => $from, 'end' => $now->utc()]])['netSen']
                : null,
        ];
    }
}
