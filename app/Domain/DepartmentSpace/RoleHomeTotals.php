<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Shared\Services\InsightsSalesAccess;
use App\Domain\Shared\Services\InvoiceSalesProjection;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Clean Look role home for the Administrator (and anyone else who may download the organisation's Sales summary): "Clinic totals", net
 * sales this month for every active branch, the same figure the Sales summary reports. Totals only: no target, claim, cash or cost, and no
 * patient. It stands behind `reports.sales.export.organisation`, the permission of the organisation-wide Sales summary, and needs an
 * active branch. Read only, never cached.
 */
final class RoleHomeTotals
{
    public const PERMISSION = 'reports.sales.export.organisation';

    public function __construct(private BranchAccessService $branches) {}

    /**
     * @return array{month: string, total: string, branches: list<array{name: string, text: string, sen: int}>, href: string}|null
     */
    public function for(User $actor): ?array
    {
        $active = $this->branches->activeBranch($actor);
        if ($active === null || ! $actor->is_active || ! $actor->can(self::PERMISSION)) {
            return null;
        }
        $rows = [];
        $sum = 0;
        $branches = Branch::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)->orderBy('code')->get();
        foreach ($branches as $branch) {
            $now = CarbonImmutable::now($branch->timezone);
            $net = InvoiceSalesProjection::netSales($actor->organisation_id, [$branch->id => ['start' => $now->startOfMonth()->utc(), 'end' => $now->utc()]])['netSen'];
            $sum += $net;
            $rows[] = ['name' => $branch->name, 'text' => SpaceDisplay::rm($net), 'sen' => $net];
        }

        return [
            'month' => CarbonImmutable::now($active->timezone)->format('F Y'),
            'total' => SpaceDisplay::rm($sum),
            'branches' => $rows,
            'href' => $actor->can('insights.view.organisation') && InsightsSalesAccess::allows($actor) ? route('insights.report', ['section' => 'sales'], absolute: false) : route('reports.daily-summary.index', absolute: false),
        ];
    }
}
