<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\HR\Roster\Services\RosterOnDuty;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\Services\QueueWaitStatsService;
use App\Domain\Visit\Billing\Overview\DirectorOverviewService;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Clean Look "Clinic right now" (Director, Finance, CA Supervisor): patients waiting and with a doctor, the average wait and, for people who
 * may open the roster, staff on shift now. Read only, never cached, counts only (no patient, no name of staff).
 *
 * Scope is decided here, not in the screen: a person who holds the organisation overview permission (Director, Finance) sees every active
 * branch; anyone else sees only their own active branch, and only with `queue.view.branch`. The staff-on-shift part additionally needs the
 * roster permission its page needs. The average wait follows `QueueWaitStatsService` (nothing below its minimum number of called patients).
 */
final class RoleHomeClinic
{
    public function __construct(
        private BranchAccessService $branches,
        private TransactionalActorAuthority $authority,
        private RosterOnDuty $onDuty,
    ) {}

    /**
     * @return array{scope: string, branches: list<array{name: string, waiting: int, withDoctor: int, averageWait: int|null, staffOnShift: int|null}>, totals: array{waiting: int, withDoctor: int, averageWait: int|null, staffOnShift: int|null, longestWait: int|null}, queueHref: string|null, rosterHref: string|null}|null
     */
    public function for(User $actor): ?array
    {
        $active = $this->branches->activeBranch($actor);
        if ($active === null || ! $actor->is_active) {
            return null;
        }
        $all = $actor->can(DirectorOverviewService::PERMISSION) && $this->authority->wouldAllow($actor, $active, DirectorOverviewService::PERMISSION);
        if (! $all && ! $actor->can('queue.view.branch')) {
            return null;
        }
        $scope = $all
            ? Branch::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)->orderBy('code')->get()
            : collect([$active]);
        $roster = $actor->canAny(['hr.roster.manage.organisation', 'hr.roster.approve.organisation']);

        $poolMinutes = 0.0;
        $poolCount = 0;
        $longest = [];
        /** @var list<array{name: string, waiting: int, withDoctor: int, averageWait: int|null, staffOnShift: int|null}> $rows */
        $rows = $scope->map(function (Branch $branch) use ($actor, $roster, &$poolMinutes, &$poolCount, &$longest): array {
            $entries = QueueEntry::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                ->whereDate('operational_date', CarbonImmutable::now($branch->timezone)->toDateString());
            $waiting = (clone $entries)->where('status', QueueEntry::STATUS_WAITING)->count();
            $serving = (clone $entries)->where('status', QueueEntry::STATUS_SERVING)->count();
            $called = (clone $entries)->whereNotNull('called_at')->get(['queued_at', 'called_at']);
            $oldest = (clone $entries)->where('status', QueueEntry::STATUS_WAITING)->min('queued_at');
            $longest[] = $oldest === null ? 0 : (int) CarbonImmutable::parse((string) $oldest, 'UTC')->diffInMinutes(now(), true);
            $minutes = $called->sum(fn (QueueEntry $e): float => max(0, $e->called_at->diffInSeconds($e->queued_at, true)) / 60);
            $poolMinutes += (float) $minutes;
            $poolCount += $called->count();
            $average = $called->count() < QueueWaitStatsService::MIN_SAMPLES ? null : (int) round((float) $minutes / $called->count());

            return [
                'name' => $branch->name,
                'waiting' => $waiting,
                'withDoctor' => $serving,
                'averageWait' => $average,
                'staffOnShift' => $roster ? count($this->onDuty->onDutyNow($branch, CarbonImmutable::now('UTC'))) : null,
            ];
        })->values()->all();

        $waitingNow = array_sum(array_column($rows, 'waiting'));

        return [
            'scope' => $all ? 'all' : 'branch',
            'branches' => $rows,
            'totals' => [
                'waiting' => $waitingNow,
                'withDoctor' => array_sum(array_column($rows, 'withDoctor')),
                'averageWait' => $poolCount < QueueWaitStatsService::MIN_SAMPLES ? null : (int) round($poolMinutes / $poolCount),
                'staffOnShift' => $roster ? array_sum(array_column($rows, 'staffOnShift')) : null,
                'longestWait' => $waitingNow > 0 ? max(0, ...$longest) : null,
            ],
            'queueHref' => $actor->can('queue.view.branch') ? route('queue.index', absolute: false) : null,
            'rosterHref' => $roster ? route('hr.roster.index', absolute: false) : null,
        ];
    }
}
