<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Visit\Billing\Overview\DirectorOverviewService;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Clean Look role home for Finance (and the Director): "Money today" across every active branch, the clinic target bar, the Panel money
 * owed with its age, and the pages to go to. Read only, never cached. The figures are the Management Overview's own
 * (`DirectorOverviewService`), so they stand behind `insights.overview.view.organisation`; each link stands behind the permission its
 * page needs and is left out otherwise. Integer sen formatted by `SpaceDisplay::rm`; no patient, no staff pay and no Panel name.
 */
final class RoleHomeFinance
{
    public function __construct(
        private BranchAccessService $branches,
        private TransactionalActorAuthority $authority,
        private DirectorOverviewService $overview,
        private BillingSpace $billing,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function for(User $actor): ?array
    {
        $active = $this->branches->activeBranch($actor);
        if ($active === null || ! $actor->can(DirectorOverviewService::PERMISSION) || ! $this->authority->wouldAllow($actor, $active, DirectorOverviewService::PERMISSION)) {
            return null;
        }
        $page = $this->overview->page($actor);
        /** @var list<array<string, mixed>> $rows */
        $rows = $page['branches'];

        $today = array_sum(array_map(static fn (array $r): int => (int) $r['sales']['todaySoFarSen'], $rows));
        $month = array_sum(array_map(static fn (array $r): int => (int) $r['target']['achievedSen'], $rows));
        $awaiting = array_sum(array_map(static fn (array $r): int => (int) $r['panel']['awaitingDecisionSen'] + (int) $r['panel']['acceptedOutstandingSen'], $rows));
        $over90 = array_sum(array_map(static fn (array $r): int => (int) $r['panel']['awaitingDecisionOver90Sen'] + (int) $r['panel']['acceptedOutstandingOver90Sen'], $rows));
        $toApprove = count(array_filter($rows, static fn (array $r): bool => $r['yesterdayClose'] === 'waiting'));

        // The clinic target adds up only the branches that have a target this month, so a branch with none never lowers the bar.
        $withTarget = array_values(array_filter($rows, static fn (array $r): bool => $r['target']['targetSen'] !== null));
        $targetSen = array_sum(array_map(static fn (array $r): int => (int) $r['target']['targetSen'], $withTarget));
        $achieved = array_sum(array_map(static fn (array $r): int => (int) $r['target']['achievedSen'], $withTarget));

        return [
            'month' => CarbonImmutable::createFromFormat('!Y-m', (string) $page['month'], $active->timezone)->format('F Y'),
            'money' => [
                'salesToday' => ['text' => SpaceDisplay::rm($today), 'href' => route('insights.overview', absolute: false)],
                'salesMonth' => ['text' => SpaceDisplay::rm($month), 'href' => route('insights.overview', absolute: false)],
                'panelOwed' => ['text' => SpaceDisplay::rm($awaiting), 'over90' => $over90 > 0 ? SpaceDisplay::rm($over90).' over 90 days' : null, 'href' => route('insights.overview', absolute: false)],
                'daysToApprove' => ['count' => $toApprove, 'href' => route('cash-closings.index', absolute: false)],
            ],
            'branches' => array_map(static fn (array $r): array => [
                'name' => (string) $r['branch'],
                'todayText' => SpaceDisplay::rm((int) $r['sales']['todaySoFarSen']),
                'todaySen' => (int) $r['sales']['todaySoFarSen'],
                'monthSen' => (int) $r['target']['achievedSen'],
                'active' => (int) $r['branchId'] === $active->id,
                'cashNotCounted' => in_array($r['yesterdayClose'], ['not_counted', 'returned'], true),
                'monthText' => SpaceDisplay::rm((int) $r['target']['achievedSen']),
                'percent' => $r['target']['percent'],
                'targetText' => $r['target']['targetSen'] === null ? null : SpaceDisplay::rm((int) $r['target']['targetSen']),
            ], $rows),
            'target' => $withTarget === [] ? null : [
                'targetText' => SpaceDisplay::rm($targetSen),
                'achievedText' => SpaceDisplay::rm($achieved),
                'percent' => $targetSen > 0 ? min(100, intdiv($achieved * 100, $targetSen)) : 0,
                'branches' => count($withTarget),
            ],
            'payLater' => $this->payLater($actor),
            'links' => $this->links($actor),
        ];
    }

    /** @return array{overdueCount: int, overdueText: string, href: string}|null */
    private function payLater(User $actor): ?array
    {
        $pay = $this->billing->payLater($actor);

        return $pay === null ? null : ['overdueCount' => $pay['overdueCount'], 'overdueText' => $pay['overdueText'], 'href' => $pay['seeAllHref']];
    }

    /** @return list<array{title: string, href: string}> */
    private function links(User $actor): array
    {
        $links = [
            [$actor->can('insights.overview.view.organisation'), 'Management Overview', route('insights.overview', absolute: false)],
            [$actor->can('outstanding.view.branch'), 'Pay later to collect', route('billing.pay-later-collections', absolute: false)],
            [$actor->can('panel.remittances.record.branch'), 'Panel payments', route('panel-remittances.index', absolute: false)],
            [$actor->canAny(['payments.reconcile.branch', 'payments.cash_closing.view.branch']), 'Daily cash closing', route('cash-closings.index', absolute: false)],
            [$actor->can('hr.labour_cost.view.organisation'), 'Labour cost', route('hr.labour-cost.index', absolute: false)],
        ];

        return array_values(array_map(static fn (array $l): array => ['title' => $l[1], 'href' => $l[2]], array_filter($links, static fn (array $l): bool => $l[0])));
    }
}
