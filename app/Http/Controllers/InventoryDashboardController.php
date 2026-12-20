<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\InventoryDashboardService;
use App\Domain\Organisation\Inventory\Services\StockValuationReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Inventory build, slice 4 (owner, 18 Dec 2026): the Reports dashboard from the prototype; read only. */
final class InventoryDashboardController extends Controller
{
    public function __invoke(Request $request, InventoryDashboardService $service, BranchAccessService $branches): Response
    {
        $filters = $request->validate([
            'period' => ['nullable', 'string', 'in:month,last,30,pick'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'branch' => ['nullable', 'string', 'max:20'],
            'metric' => ['nullable', 'string', 'in:units,sales'],
        ]);
        $dashboard = $service->page($request->user(), $filters);

        // Owner, 21 Dec 2026 (card A): the prototype's Margin and Stock value at cost tiles, only for people who may see
        // cost (the valuation permission), from the stock value report over the same period (at most its 92 days).
        $cost = null;
        $active = $branches->activeBranch($request->user());
        if ($active !== null && $request->user()->can(StockValuationReportService::PERMISSION)) {
            $to = CarbonImmutable::parse($dashboard['period']['to']);
            $from = CarbonImmutable::parse($dashboard['period']['from'])->max($to->subDays(StockValuationReportService::MAX_DAYS - 1));
            try {
                $summary = app(StockValuationReportService::class)->report($request->user(), $active, ['branch' => $dashboard['filters']['branch'], 'from' => $from->toDateString(), 'to' => $to->toDateString()])['summary'];
                $cost = ['marginPercent' => $summary['marginPercent'], 'stockValueSen' => $summary['stockValueSen']];
            } catch (ValidationException) {
                $cost = null;
            }
        }

        return Inertia::render('Inventory/Dashboard', ['dashboard' => [...$dashboard, 'cost' => $cost]]);
    }
}
