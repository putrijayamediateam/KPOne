<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Shared\Services\PanelSummaryReportService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Clean Look role home for the Panel Officer (and anyone else who may open these pages): "Panel work at <Branch>", the Panel figures and the
 * Panel price changes waiting. Read only and never cached. Every part reads the service its own page uses, for the person's active branch
 * (price changes are organisation-wide, as their page is), behind the permission that page needs; a missing permission leaves that part out.
 * Money is integer sen formatted by `SpaceDisplay::rm`; no patient, claim number or Panel name leaves here.
 */
final class RoleHomePanel
{
    public function __construct(
        private BranchAccessService $branches,
        private PanelSpace $panel,
        private PanelSummaryReportService $summary,
    ) {}

    /**
     * @return array{branchName: string, work: array{toClaim: array{count: int, href: string}, overdue: array{count: int, href: string}, followUp: array{count: int, href: string}|null}|null, figures: array{rows: list<array{key: string, label: string, text: string, over90: string|null, href: string}>, href: string}|null, priceChanges: array{count: int, href: string}|null}|null
     */
    public function for(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null) {
            return null;
        }
        $home = [
            'branchName' => $branch->name,
            'work' => $this->work($actor),
            'figures' => $this->figures($actor),
            'priceChanges' => $this->priceChanges($actor),
        ];

        return $home['work'] === null && $home['figures'] === null && $home['priceChanges'] === null ? null : $home;
    }

    /**
     * The Panel Claims lists' own counts: approved Panel invoices still to claim, those overdue, and claims to follow up.
     *
     * @return array{toClaim: array{count: int, href: string}, overdue: array{count: int, href: string}, followUp: array{count: int, href: string}|null}|null
     */
    private function work(User $actor): ?array
    {
        $toClaim = $this->panel->toClaim($actor);
        if ($toClaim === null) {
            return null;
        }
        $follow = $this->panel->followUp($actor);

        return [
            'toClaim' => ['count' => $toClaim['pending'], 'href' => route('panel-claims.index', ['tab' => 'pending'], absolute: false)],
            'overdue' => ['count' => $toClaim['overdue'], 'href' => route('panel-claims.index', ['tab' => 'overdue'], absolute: false)],
            'followUp' => $follow === null ? null : ['count' => $follow['total'], 'href' => route('panel-claims.follow-up', absolute: false)],
        ];
    }

    /**
     * What the Panel summary report adds up for this branch to date: money waiting for a Panel's decision, accepted but not yet paid, and
     * not yet claimed, each with the part older than 90 days.
     *
     * @return array{rows: list<array{key: string, label: string, text: string, over90: string|null, href: string}>, href: string}|null
     */
    private function figures(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null || ! $actor->can('reports.panel_summary.view.branch')) {
            return null;
        }
        $t = $this->summary->totals($actor->organisation_id, $branch);
        $href = route('reports.panel-summary.index', absolute: false);
        $row = static fn (string $key, string $label, int $sen, int $over90): array => [
            'key' => $key, 'label' => $label, 'text' => SpaceDisplay::rm($sen),
            'over90' => $over90 > 0 ? SpaceDisplay::rm($over90).' over 90 days' : null, 'href' => $href,
        ];

        return ['rows' => [
            $row('awaiting', 'Waiting for a Panel decision', $t['awaitingDecisionSen'], $t['awaitingDecisionOver90Sen']),
            $row('outstanding', 'Accepted, not paid yet', $t['acceptedOutstandingSen'], $t['acceptedOutstandingOver90Sen']),
            $row('unclaimed', 'Not claimed yet', $t['unclaimedSen'], $t['unclaimedOver90Sen']),
        ], 'href' => $href];
    }

    /**
     * Panel price changes proposed and not yet decided, for people who may open that page (propose or approve).
     *
     * @return array{count: int, href: string}|null
     */
    private function priceChanges(User $actor): ?array
    {
        if (! $actor->canAny(['panel.prices.propose.organisation', 'panel.prices.approve.organisation'])) {
            return null;
        }

        return [
            'count' => (int) DB::table('price_change_proposals')->where('organisation_id', $actor->organisation_id)->where('status', 'proposed')->count(),
            'href' => route('panel-price-changes.index', absolute: false),
        ];
    }
}
