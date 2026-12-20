<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\InventoryReportPeriod;
use App\Domain\Organisation\Inventory\Services\ServicePerformanceReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ServicePerformanceController extends Controller
{
    /** Owner, 21 Dec 2026 (card A): the prototype's "Service performance" report, same permission as medicine sales. */
    public function __invoke(Request $request, ServicePerformanceReportService $service, BranchAccessService $branches): Response
    {
        $branch = $branches->activeBranch($request->user());
        abort_unless($branch !== null && $branch->organisation_id === $request->user()->organisation_id && $branches->hasEffectiveAssignment($request->user(), $branch), 404);
        $zone = (string) ($branch->timezone ?: config('app.timezone'));
        try {
            $period = InventoryReportPeriod::from($request->query(), $zone);
        } catch (ValidationException) {
            $period = InventoryReportPeriod::from([], $zone);
        }
        try {
            $report = $service->report($request->user(), $branch, ['branch' => $request->query('branch'), 'from' => $period['from'], 'to' => $period['to']]);
        } catch (ValidationException $e) {
            $report = [...$service->report($request->user(), $branch, ['from' => $period['from'], 'to' => $period['to']]), 'refused' => array_values(array_map(fn (array $messages): string => (string) $messages[0], $e->errors()))];
        }

        return Inertia::render('Inventory/ServicePerformance', ['report' => $report, 'period' => $period]);
    }
}
