<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\HR\Roster\Services\RosterOnDuty;
use App\Domain\Queue\Services\QueueWaitStatsService;
use App\Domain\Visit\Billing\Services\CashClosingService;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Clean Look role homes (CA, CA Supervisor, Resident Doctor): the "<Branch> today" tiles and "Branch watch" on My day. Read only and
 * never cached. Every part is the person's own active branch, behind the permission its own page already needs, so a missing permission
 * leaves that part out (null). Counts and a cash status only: no patient name, no amount other than the cash closing status word, and no
 * figure about another branch.
 */
final class RoleHomeBranch
{
    public function __construct(
        private BranchAccessService $branches,
        private QueueWaitStatsService $waits,
        private CashClosingService $closings,
        private PharmacySpace $pharmacy,
        private FrontDeskSpace $frontDesk,
        private RosterOnDuty $onDuty,
        private StockSpace $stock,
    ) {}

    /**
     * @return array{branchName: string, patientsToday: array{today: int, lastWeek: int, thisMonth: int, href: string}|null, averageWait: array{minutes: int|null, samples: int}|null, cashYesterday: array{status: string, text: string, href: string, due: bool, date: string}|null}|null
     */
    public function today(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null) {
            return null;
        }

        return [
            'branchName' => $branch->name,
            'patientsToday' => $this->patients($actor),
            'averageWait' => $this->averageWait($actor, $branch->id),
            'cashYesterday' => $this->cashYesterday($actor),
        ];
    }

    /**
     * Registered visits (not cancelled) on the branch-local day against the same weekday a week earlier, up to the same time of day.
     *
     * @return array{today: int, lastWeek: int, thisMonth: int, href: string}|null
     */
    public function patients(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null || ! $actor->can('visits.view.branch')) {
            return null;
        }
        $now = CarbonImmutable::now($branch->timezone);
        $start = $now->startOfDay();
        $lastStart = $start->subDays(7);
        $count = fn (CarbonImmutable $from, CarbonImmutable $to): int => Visit::query()
            ->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->whereNull('cancelled_at')
            ->where('registered_at', '>=', $from->utc())->where('registered_at', '<', $to->utc())
            ->count();

        return [
            'today' => $count($start, $now->addSecond()),
            'lastWeek' => $count($lastStart, $now->subDays(7)->addSecond()),
            'thisMonth' => $count($now->startOfMonth(), $now->addSecond()),
            'href' => route('registration.index', absolute: false),
        ];
    }

    /** @return array{minutes: int|null, samples: int}|null */
    public function averageWait(User $actor, int $branchId): ?array
    {
        if (! $actor->can('queue.view.branch')) {
            return null;
        }
        $stats = $this->waits->forActiveBranch($actor, $branchId);

        return ['minutes' => $stats['averageWaitMinutes'], 'samples' => $stats['samples']];
    }

    /**
     * Yesterday's closing status only (the word, never an amount), for people who may open Cash closing.
     *
     * @return array{status: string, text: string, href: string, due: bool, date: string}|null
     */
    public function cashYesterday(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null || ! $actor->canAny(['payments.reconcile.branch', 'payments.cash_closing.view.branch'])) {
            return null;
        }
        $date = CarbonImmutable::now($branch->timezone)->subDay()->toDateString();
        $page = $this->closings->page($actor, $date);
        $words = ['approved' => 'Closed and approved', 'waiting' => 'Counted, waiting for approval', 'returned' => 'Returned for a recount', 'not_counted' => 'Not counted'];

        return [
            'status' => (string) $page['status'],
            'text' => $words[$page['status']] ?? (string) $page['status'],
            'href' => route('cash-closings.index', ['date' => $date], absolute: false),
            // Only a day the clinic really has to count: the month view's rule (never before the clinic's first count).
            'due' => in_array($this->closings->status($branch, CarbonImmutable::parse($date, $branch->timezone)), ['not_counted', 'returned'], true),
            'date' => $date,
        ];
    }

    /**
     * Branch watch: staff on shift now (only for people who may open the whole roster) and patients marked not ready to call, each with the page that lists them.
     *
     * @return array{staffOnShift: array{count: int, href: string}|null, notReady: array{count: int, href: string}|null}|null
     */
    public function watch(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null) {
            return null;
        }
        $waiting = $this->frontDesk->waiting($actor);
        $notReady = $waiting === null ? null : count(array_filter($waiting['all'], static fn (array $r): bool => $r['notReady'] !== null));
        $onShift = $actor->canAny(['hr.roster.manage.organisation', 'hr.roster.approve.organisation']) ? count($this->onDuty->onDutyNow($branch, CarbonImmutable::now('UTC'))) : null;

        return [
            'staffOnShift' => $onShift === null ? null : ['count' => $onShift, 'href' => route('hr.roster.index', absolute: false)],
            'notReady' => $notReady === null ? null : ['count' => $notReady, 'href' => route('registration.index', absolute: false)],
        ];
    }

    /**
     * "Branch money and stock" (CA Supervisor and anyone else with these pages): this branch's cash difference so far this month, the
     * items to order (at or below their reorder level and not already on order, the one stock rule for the home: Branch watch has no
     * separate low stock figure) and the batches that expire soon, each behind the permission its own page needs, for the active
     * branch only. A sales target is not here: the only page that shows a branch target needs `sales_targets.manage.organisation`.
     * Null when the person may open none of the three.
     *
     * @return array{cash: array{month: string, text: string, direction: string, days: int, notCounted: int, href: string}|null, reorder: array{count: int, href: string}|null, expiring: array{count: int, windowDays: int, href: string}|null}|null
     */
    public function money(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null) {
            return null;
        }
        $cash = null;
        if ($actor->canAny(['payments.reconcile.branch', 'payments.cash_closing.view.branch'])) {
            $month = $this->closings->month($actor, null);
            $difference = (int) $month['summary']['differenceSen'];
            $cash = [
                'month' => CarbonImmutable::createFromFormat('!Y-m', (string) $month['month'], $branch->timezone)->format('F Y'),
                'text' => $difference === 0 ? 'No difference' : SpaceDisplay::rm(abs($difference)).($difference < 0 ? ' short' : ' over'),
                'direction' => $difference === 0 ? 'none' : ($difference < 0 ? 'short' : 'over'),
                'days' => count(array_filter((array) $month['rows'], static fn (array $r): bool => ($r['differenceSen'] ?? 0) !== 0 && $r['differenceSen'] !== null)),
                'notCounted' => (int) $month['summary']['notCounted'],
                'href' => route('cash-closings.month', absolute: false),
            ];
        }
        $reorder = $this->stock->reorderNeeded($actor);
        $watch = $this->pharmacy->stockWatch($actor);
        $out = [
            'cash' => $cash,
            'reorder' => $reorder === null ? null : ['count' => $reorder['total'], 'href' => route('inventory.reorder-suggestions', absolute: false)],
            'expiring' => $watch === null ? null : ['count' => $watch['expiring'], 'windowDays' => $watch['windowDays'], 'href' => route('inventory.stock-review', absolute: false)],
        ];

        return $out['cash'] === null && $out['reorder'] === null && $out['expiring'] === null ? null : $out;
    }
}
