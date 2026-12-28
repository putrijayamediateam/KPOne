<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\StockValuationReportService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Shared\Services\ClinicInsightsReportService;
use App\Domain\Shared\Services\ClinicInsightsService;
use App\Domain\Shared\Services\DailyReportExportService;
use App\Domain\Shared\Services\InsightsBranchScope;
use App\Domain\Shared\Services\InsightsSalesAccess;
use App\Domain\Shared\Services\SalesSummaryExportService;
use App\Domain\Visit\Billing\Overview\DirectorOverviewService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClinicInsightsController extends Controller
{
    public function today(Request $request, ClinicInsightsService $insights, InsightsBranchScope $scope): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $filters = $request->validate([
            'branch' => ['sometimes', 'string', 'max:40'],
        ]);
        // INS-BM-1: a branch-only account (for example the Branch Manager or a CA) sees its active branch only.
        $branch = $scope->resolve($actor, $filters['branch'] ?? null);

        $report = $insights->today($actor, $branch);
        $canSeeSales = InsightsSalesAccess::allows($actor);

        return Inertia::render('Insights/Today', [
            'branch' => $branch,
            'branches' => $scope->pickerBranches($actor, $insights->todayBranches($actor)),
            'canSeeAllBranches' => $scope->seesOrganisation($actor),
            'canSeeSales' => $canSeeSales,
            'report' => $canSeeSales ? $report : InsightsSalesAccess::todayWithoutSales($report),
            'canOverview' => $actor->can(DirectorOverviewService::PERMISSION),
        ]);
    }

    /** BIL-31: the Management Overview (owner item 32, P8). Rules live in DirectorOverviewService. */
    public function overview(Request $request, DirectorOverviewService $overview): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        // The Ask KPJaya drawer only calls the paths that are switched on and allowed for this person, so a switched-off path costs no failed request.
        return Inertia::render('Insights/Overview', [
            'canOverview' => true,
            'overview' => $overview->page($actor),
        ]);
    }

    public function report(Request $request, ClinicInsightsReportService $insights, InsightsBranchScope $scope, StockValuationReportService $valuation, BranchAccessService $access, string $section): Response
    {
        abort_unless(in_array($section, ['sales', 'in-clinic', 'payments', 'inventory', 'patients'], true), 404);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $canSeeSales = InsightsSalesAccess::allows($actor);
        abort_unless($canSeeSales || ! in_array($section, ['sales', 'payments'], true), 403);

        $filters = $request->validate([
            'branch' => ['sometimes', 'string', 'max:40'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'doctor' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
        // Owner, 28 Dec 2026 (Reports idea 2): a section opens on this month so far.
        $today = CarbonImmutable::now('Asia/Kuala_Lumpur');
        $to = $filters['to'] ?? $today->toDateString();
        $from = $filters['from'] ?? min($to, $today->startOfMonth()->toDateString());
        if ($to < $from) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }
        // INS-BM-1: a branch-only account (for example the Branch Manager or a CA) sees its active branch only, and its download links follow.
        $branch = $scope->resolve($actor, $filters['branch'] ?? null);
        // INS-BM-3: a branch-only account's doctor choices are its branch's doctors, and any other doctor is refused.
        $doctors = $scope->doctorOptions($actor, $insights);
        $scope->enforceDoctor($actor, isset($filters['doctor']) ? (int) $filters['doctor'] : null, $insights, $doctors);

        $data = $insights->report($actor, $section, $branch, $from, $to, isset($filters['doctor']) ? (int) $filters['doctor'] : null);
        if ($section === 'inventory') {
            $data['report']['cost'] = $this->stockCost($actor, $access, $valuation, $branch, $from, $to);
            if (! $canSeeSales) {
                unset($data['report']['medicineSales']);
            }
        }

        return Inertia::render('Insights/Report', [
            'canSeeSales' => $canSeeSales,
            'canOverview' => $actor->can(DirectorOverviewService::PERMISSION),
            'dailyDownloadUrl' => in_array($section, ['sales', 'payments'], true) && $actor->can($section === 'sales' ? SalesSummaryExportService::PERMISSION : DailyReportExportService::PAYMENTS_PERMISSION) ? route($section === 'sales' ? 'insights.daily-sales.download' : 'insights.daily-receipts.download', ['from' => $from, 'to' => $to, 'branch' => $branch, 'doctor' => $filters['doctor'] ?? null]) : null,
            'summaryDownloadUrl' => $section === 'sales' && $actor->can(SalesSummaryExportService::PERMISSION) ? route('insights.sales-summary.download', ['from' => $from, 'to' => $to, 'branch' => $branch, 'doctor' => $filters['doctor'] ?? null]) : null,
            'filters' => [
                'section' => $section,
                'branch' => $branch,
                'from' => $from,
                'to' => $to,
                'doctor' => isset($filters['doctor']) ? (int) $filters['doctor'] : null,
            ],
            'branches' => $scope->pickerBranches($actor, $insights->branches($actor)),
            'canSeeAllBranches' => $scope->seesOrganisation($actor),
            'doctors' => $doctors,
            'data' => $data,
        ]);
    }

    /**
     * Stock value and cost of stock used, from the Stock value report, only for people who may see cost. That report
     * covers at most its 92 days, so a longer range gives the value at its end and no cost of stock used.
     *
     * @return array{valueSen: int, usedSen: int|null, uncostedItems: int}|null
     */
    private function stockCost(User $actor, BranchAccessService $access, StockValuationReportService $valuation, string $branch, string $from, string $to): ?array
    {
        $active = $access->activeBranch($actor);
        if ($active === null || ! $actor->can(StockValuationReportService::PERMISSION)) {
            return null;
        }
        $end = min($to, CarbonImmutable::now($active->timezone)->toDateString());
        $start = CarbonImmutable::parse($end)->subDays(StockValuationReportService::MAX_DAYS - 1)->toDateString();
        $scope = $branch === 'all' ? 'all' : (string) Branch::query()->where('organisation_id', $actor->organisation_id)->where('code', $branch)->value('id');
        $summary = $valuation->report($actor, $active, ['branch' => $scope, 'from' => min($end, max($from, $start)), 'to' => $end])['summary'];

        return [
            'valueSen' => $summary['stockValueSen'],
            'usedSen' => $from < $start ? null : $summary['cogsSen'],
            'uncostedItems' => $summary['uncostedSkus'],
        ];
    }

    public function downloadSalesSummary(Request $request, SalesSummaryExportService $exports, InsightsBranchScope $scope): StreamedResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        try {
            $filters = $request->validate([
                'branch' => ['sometimes', 'string', 'max:40'],
                'from' => ['sometimes', 'date_format:Y-m-d'],
                'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
                'doctor' => ['sometimes', 'nullable', 'integer', 'min:1'],
            ]);
            $default = CarbonImmutable::now('Asia/Kuala_Lumpur')->subDay()->toDateString();
            $result = $exports->download($actor, $filters['branch'] ?? $scope->defaultScope($actor), $filters['from'] ?? $default, $filters['to'] ?? $default, isset($filters['doctor']) ? (int) $filters['doctor'] : null);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('insights.report', ['section' => 'sales']));
        }

        return response()->streamDownload(static function () use ($result): void {
            echo $result['csv'];
        }, $result['name'], ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    public function downloadDailyReport(Request $request, DailyReportExportService $exports, InsightsBranchScope $scope, string $dataset): StreamedResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $section = $dataset === 'daily_sales' ? 'sales' : 'payments';
        try {
            $filters = $request->validate([
                'branch' => ['sometimes', 'string', 'max:40'],
                'from' => ['sometimes', 'date_format:Y-m-d'],
                'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
                'doctor' => ['sometimes', 'nullable', 'integer', 'min:1'],
            ]);
            $default = CarbonImmutable::now('Asia/Kuala_Lumpur')->subDay()->toDateString();
            $result = $exports->download($actor, $dataset, $filters['branch'] ?? $scope->defaultScope($actor), $filters['from'] ?? $default, $filters['to'] ?? $default, isset($filters['doctor']) ? (int) $filters['doctor'] : null);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('insights.report', ['section' => $section]));
        }

        return response()->streamDownload(static function () use ($result): void {
            echo $result['csv'];
        }, $result['name'], ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
