<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\InventoryReportExportService;
use App\Domain\Organisation\Inventory\Services\InventoryReportPeriod;
use App\Domain\Organisation\Inventory\Services\StockJournalSummaryService;
use App\Domain\Organisation\Inventory\Services\StockValuationReportService;
use App\Domain\Organisation\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** STK-28: stock value, cost of goods sold, margin and losses (Director only; KPJaya defaults, not accounting advice). */
final class StockValuationController extends Controller
{
    public function __invoke(Request $request, StockValuationReportService $service, BranchAccessService $branches): Response
    {
        $branch = $branches->activeBranch($request->user());
        abort_unless($branch !== null && $branch->organisation_id === $request->user()->organisation_id && $branches->hasEffectiveAssignment($request->user(), $branch), 404);
        // Owner, 21 Dec 2026 (card A): the prototype's period filter sets From and To (at most the report's 92 days).
        $period = InventoryReportPeriod::from($request->query(), (string) ($branch->timezone ?: config('app.timezone')));
        // A preset longer than the report's 92 days starts later; a chosen range is refused with its reason, as before.
        $from = $period['key'] === 'pick' ? $period['from'] : max($period['from'], CarbonImmutable::parse($period['to'])->subDays(StockValuationReportService::MAX_DAYS - 1)->toDateString());
        try {
            $report = $service->report($request->user(), $branch, [...$request->only(['branch']), 'from' => $from, 'to' => $period['to']]);
        } catch (ValidationException $e) {
            // A refused filter shows the default period, with its reason on the page (no redirect, so nothing is lost).
            $report = [...$service->report($request->user(), $branch, []), 'refused' => array_values(array_map(fn (array $messages): string => (string) $messages[0], $e->errors()))];
            $period = InventoryReportPeriod::from([], (string) ($branch->timezone ?: config('app.timezone')));
            $from = $period['from'];
        }

        return Inertia::render('Inventory/StockValue', ['report' => $report, 'period' => [...$period, 'from' => $from], 'canDownload' => InventoryReportExportService::mayDownload($request->user(), 'stock-value')]);
    }

    /** Owner, 21 Dec 2026 (card A): the prototype's "Monthly journal summary" report, the month of the chosen period. */
    public function journalSummary(Request $request, StockJournalSummaryService $service, BranchAccessService $branches): Response
    {
        $branch = $branches->activeBranch($request->user());
        abort_unless($branch !== null && $branch->organisation_id === $request->user()->organisation_id && $branches->hasEffectiveAssignment($request->user(), $branch), 404);
        $period = InventoryReportPeriod::from($request->query(), (string) ($branch->timezone ?: config('app.timezone')));
        $month = substr($period['to'], 0, 7);
        $scope = (string) $request->query('branch', 'all');
        try {
            $summary = $service->summary($request->user(), $branch, ['branch' => $scope, 'month' => $month]);
        } catch (ValidationException) {
            $summary = $service->summary($request->user(), $branch, ['branch' => 'all', 'month' => $month]);
        }
        $options = [['value' => 'all', 'label' => 'All branches'], ...Branch::query()->where('organisation_id', $request->user()->organisation_id)->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(fn ($b): array => ['value' => (string) $b->id, 'label' => (string) $b->name])->all()];

        // A journal is one month: the month the period ends in.
        $period['label'] = CarbonImmutable::parse($month.'-01')->format('F Y').($summary['toDate'] ? ' (month to date)' : '');

        return Inertia::render('Inventory/JournalSummary', ['summary' => $summary, 'period' => $period, 'branches' => $options]);
    }

    /** STK-29: the monthly journal summary CSV (Director only). Nothing is kept on the server. */
    public function journal(Request $request, StockJournalSummaryService $service, BranchAccessService $branches): HttpResponse
    {
        $branch = $branches->activeBranch($request->user());
        abort_unless($branch !== null && $branch->organisation_id === $request->user()->organisation_id && $branches->hasEffectiveAssignment($request->user(), $branch), 404);
        $file = $service->csv($request->user(), $branch, $request->only(['branch', 'month']));

        return response($file['csv'], 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
