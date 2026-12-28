<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Dispensary\Services\DispensaryReturnService;
use App\Domain\Organisation\Inventory\Services\CycleCountService;
use App\Domain\Organisation\Inventory\Services\DifferenceReportService;
use App\Domain\Organisation\Inventory\Services\GovernedStockService;
use App\Domain\Organisation\Inventory\Services\InventoryReportExportService;
use App\Domain\Organisation\Inventory\Services\InventoryReportPeriod;
use App\Domain\Organisation\Inventory\Services\StockControlSummaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class GovernedStockController extends Controller
{
    public function counts(Request $request, GovernedStockService $service, CycleCountService $cycle, BranchAccessService $branches, StockControlSummaryService $summary): Response
    {
        $stock = $service->page($request->user(), 'count', $request->query());
        $branch = $branches->activeBranch($request->user());
        abort_unless($branch !== null, 403);

        // STK-23: counts due by ABC class, after page() has checked the viewer and the branch.
        return Inertia::render('Inventory/GovernedStock', ['stock' => [...$stock, 'cycle' => $cycle->due($request->user(), $branch, max(1, $request->integer('cycle_page', 1))), 'takes' => $summary->stockTakes($request->user())], 'canDownload' => InventoryReportExportService::mayDownload($request->user(), 'count-results')]);
    }

    /** STK-23: open STK-5 count cases for every batch of a SKU at a location. */
    /** Menu 5 (owner, 15 Dec 2026): the Stock management tab, read only. */
    public function management(Request $request, StockControlSummaryService $summary): Response
    {
        // Owner, 21 Dec 2026 (card A): the prototype's period filter, in the active branch's time zone.
        $zone = (string) (app(BranchAccessService::class)->activeBranch($request->user())?->timezone ?: config('app.timezone'));
        try {
            $period = InventoryReportPeriod::from($request->query(), $zone);
        } catch (ValidationException) {
            $period = InventoryReportPeriod::from([], $zone);
        }

        return Inertia::render('Inventory/StockManagement', ['summary' => $summary->page($request->user(), $period), 'period' => $period]);
    }

    public function startCycleCount(Request $request, CycleCountService $cycle): RedirectResponse
    {
        try {
            ['opened' => $opened, 'more' => $more] = $request->has('class')
                ? $cycle->startClass($request->user(), $request->only(['expected_branch_id', 'retry_key', 'class', 'central']))
                : ['opened' => $cycle->start($request->user(), $request->only(['expected_branch_id', 'retry_key', 'sku_public_id', 'location_public_id'])), 'more' => false];
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('inventory.governed-counts'));
        }

        $message = $opened === 0 ? 'A count is already open for every batch here.' : ($opened === 1 ? '1 batch is ready to count.' : "{$opened} batches are ready to count.");
        Inertia::flash('toast', ['type' => 'success', 'message' => $more ? $message.' More items are left: press Start again to open the rest.' : $message]);

        return to_route('inventory.governed-counts');
    }

    public function writeoffs(Request $request, GovernedStockService $service): Response
    {
        $stock = $service->page($request->user(), 'writeoff', $request->query());
        // UI parity (owner, 20 Dec 2026): the prototype's "Reported differences" and "Patient returns" cards. Patient
        // returns show only to someone who may check them (a CA Supervisor), without the patient's name.
        $actor = $request->user();
        $returns = null;
        if ($actor->can('dispensary.view.branch') && $actor->can(DispensaryReturnService::CHECK) && $actor->hasRole('ca_supervisor')) {
            $list = app(DispensaryReturnService::class)->waitingList($actor, 1, 'waiting', 'all', false);
            $returns = ['total' => $list['total'], 'rows' => array_map(fn (array $row): array => ['publicId' => $row['publicId'], 'medicine' => $row['medicine'],
                'quantity' => $row['quantity'], 'unit' => $row['unit'], 'recordedAt' => $row['recordedAt'], 'controlled' => $row['controlled']], $list['rows'])];
        }

        return Inertia::render('Inventory/GovernedStock', ['stock' => $stock, 'differenceReports' => app(DifferenceReportService::class)->openAtBranch($actor), 'patientReturns' => $returns]);
    }

    public function store(Request $request, string $kind, GovernedStockService $service): RedirectResponse
    {
        $destination = $kind === 'count' ? 'inventory.governed-counts' : 'inventory.governed-writeoffs';
        try {
            $id = $service->propose($request->user(), $kind, $request->all());
        } catch (ValidationException $e) {
            throw $e->redirectTo(route($destination));
        }
        if ($kind === 'writeoff') {
            // Prototype wording (owner, 21 Dec 2026).
            $number = GovernedStockService::writeoffNumbers((int) $request->user()->organisation_id, [$id])[$id] ?? 'Write-off';
            Inertia::flash('toast', ['type' => 'success', 'message' => "Write-off {$number} waits for another person to approve. Stock leaves only after approval."]);
        }

        return to_route($destination);
    }

    public function act(Request $request, int $governedCase, string $action, GovernedStockService $service): RedirectResponse
    {
        $destination = $request->input('return_to') === 'writeoff' ? 'inventory.governed-writeoffs' : 'inventory.governed-counts';
        try {
            $service->act($request->user(), $governedCase, $action, $request->all());
        } catch (ValidationException $e) {
            throw $e->redirectTo(route($destination));
        }

        return to_route($destination);
    }
}
