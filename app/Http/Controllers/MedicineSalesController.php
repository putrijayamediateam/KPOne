<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\InventoryReportExportService;
use App\Domain\Organisation\Inventory\Services\InventoryReportPeriod;
use App\Domain\Organisation\Inventory\Services\MedicineSalesReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** STK-44: the medicine sales page (Director and Finance Officer; KPJaya defaults, not accounting advice). */
final class MedicineSalesController extends Controller
{
    public function __invoke(Request $request, MedicineSalesReportService $service, BranchAccessService $branches): Response
    {
        $branch = $branches->activeBranch($request->user());
        abort_unless($branch !== null && $branch->organisation_id === $request->user()->organisation_id && $branches->hasEffectiveAssignment($request->user(), $branch), 404);
        // Owner, 21 Dec 2026 (card A): the prototype's period filter replaces the month picker.
        try {
            $period = InventoryReportPeriod::from($request->query(), (string) ($branch->timezone ?: config('app.timezone')));
        } catch (ValidationException) {
            $period = InventoryReportPeriod::from([], (string) ($branch->timezone ?: config('app.timezone')));
        }
        try {
            $report = $service->report($request->user(), $branch, [...$request->only(['branch', 'rank', 'below_page', 'month']), 'from' => $period['from'], 'to' => $period['to']]);
        } catch (ValidationException $e) {
            // A refused filter shows the default view, with its reason on the page (no redirect, so nothing is lost).
            $period = InventoryReportPeriod::from([], (string) ($branch->timezone ?: config('app.timezone')));
            $report = [...$service->report($request->user(), $branch, ['from' => $period['from'], 'to' => $period['to']]), 'refused' => array_values(array_map(fn (array $messages): string => (string) $messages[0], $e->errors()))];
        }

        // Menu 6 (owner, 15 Dec 2026): Self pay vs panel is the same report, shown by who pays.
        return Inertia::render($request->routeIs('inventory.payer-mix') ? 'Inventory/PayerMix' : 'Inventory/MedicineSales', ['report' => $report, 'period' => $period, 'canDownload' => InventoryReportExportService::mayDownload($request->user(), 'medicine-sales')]);
    }
}
