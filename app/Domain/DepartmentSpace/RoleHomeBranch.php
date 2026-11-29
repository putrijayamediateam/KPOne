<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Approvals\ApprovalInbox;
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
        private ApprovalInbox $inbox,
        private CashClosingService $closings,
        private PharmacySpace $pharmacy,
        private FrontDeskSpace $frontDesk,
        private RosterOnDuty $onDuty,
    ) {}

    /**
     * @return array{branchName: string, patientsToday: array{today: int, lastWeek: int, href: string}|null, averageWait: array{minutes: int|null, samples: int}|null, approvalsWaiting: int|null, cashYesterday: array{status: string, text: string, href: string}|null}|null
     */
    public function today(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null) {
            return null;
        }
        $summary = $this->inbox->summary($actor);

        return [
            'branchName' => $branch->name,
            'patientsToday' => $this->patients($actor),
            'averageWait' => $this->averageWait($actor, $branch->id),
            'approvalsWaiting' => $summary['showNumber'] ? $summary['total'] : null,
            'cashYesterday' => $this->cashYesterday($actor),
        ];
    }

    /**
     * Registered visits (not cancelled) on the branch-local day against the same weekday a week earlier, up to the same time of day.
     *
     * @return array{today: int, lastWeek: int, href: string}|null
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
     * @return array{status: string, text: string, href: string}|null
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
        ];
    }

    /**
     * Branch watch: low stock, staff on shift now (only for people who may open the whole roster) and patients marked not ready to call, each with the page that lists them.
     *
     * @return array{lowStock: array{count: int, href: string}|null, staffOnShift: array{count: int, href: string}|null, notReady: array{count: int, href: string}|null}|null
     */
    public function watch(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null) {
            return null;
        }
        $stock = $this->pharmacy->stockWatch($actor);
        $waiting = $this->frontDesk->waiting($actor);
        $notReady = $waiting === null ? null : count(array_filter($waiting['all'], static fn (array $r): bool => $r['notReady'] !== null));
        $onShift = $actor->canAny(['hr.roster.manage.organisation', 'hr.roster.approve.organisation']) ? count($this->onDuty->onDutyNow($branch, CarbonImmutable::now('UTC'))) : null;

        return [
            'lowStock' => $stock === null ? null : ['count' => $stock['lowStock'], 'href' => route('inventory.stock-review', absolute: false)],
            'staffOnShift' => $onShift === null ? null : ['count' => $onShift, 'href' => route('hr.roster.index', absolute: false)],
            'notReady' => $notReady === null ? null : ['count' => $notReady, 'href' => route('registration.index', absolute: false)],
        ];
    }
}
