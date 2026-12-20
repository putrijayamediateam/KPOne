<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\DifferenceReportService;
use App\Domain\Organisation\Inventory\Services\InventoryStockReviewService;
use App\Domain\Organisation\Inventory\Services\StockHealthService;
use App\Domain\Organisation\Inventory\Services\StockUnitQuantity;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class InventoryStockReviewController extends Controller
{
    public function index(Request $request, InventoryStockReviewService $service, BranchAccessService $branches): Response
    {
        // STK-42: the at-risk section (with value for cost viewers) comes only from here, never from page().
        $review = $service->page($request->user(), $request->query());
        // STK-45: Report a difference on Expiring and Expired rows (one batch each), never on Low stock rows. Attached
        // here, not in page(), so the Pharmacy and Ask spaces that also read page() never receive it.
        $differences = app(DifferenceReportService::class)->forRows($request->user(), $branches->activeBranch($request->user()), array_values(array_map(
            fn (array $row): int => (int) $row['item_id'],
            [...$review['lists']['expiring']['rows'], ...$review['lists']['expired']['rows']],
        )));
        foreach (['expiring', 'expired'] as $kind) {
            foreach ($review['lists'][$kind]['rows'] as $i => $row) {
                if (isset($differences[(int) $row['item_id']])) {
                    $review['lists'][$kind]['rows'][$i]['difference'] = $differences[(int) $row['item_id']];
                }
            }
        }

        // STK-45: the Report a difference sheet, for P10 holders only.
        return Inertia::render('Inventory/StockReview', ['review' => $review, 'atRisk' => $service->atRisk($request->user(), $request->query()),
            'differences' => $request->user()->can(DifferenceReportService::PERMISSION) ? ['canReport' => true, 'expectedBranchId' => $review['branchId']] : ['canReport' => false]]);
    }

    /**
     * Owner, 21 Dec 2026 (card A, prototype "Expiry risk"): stock expiring within 6 months at the active branch, and
     * whether it is used up before it expires at the last 90 days' pace. Read only, like the at-risk section above.
     */
    public function expiryRisk(Request $request, InventoryStockReviewService $service, StockHealthService $health, BranchAccessService $branches): Response
    {
        $atRisk = $service->atRisk($request->user(), $request->only(['at_risk_page']));
        $branch = $branches->activeBranch($request->user());
        $zone = (string) ($branch?->timezone ?: config('app.timezone'));
        $locations = array_values(array_unique(array_map(fn (array $r): int => (int) $r['location_id'], $atRisk['rows'])));
        $used = $health->used((int) $request->user()->organisation_id, StockHealthService::holdingSince($zone), $locations);
        $rows = array_map(function (array $r) use ($used): array {
            $have = StockUnitQuantity::scaled((string) $r['quantity'], true);
            $usable = intdiv(($used[$r['location_id'].':'.$r['sku_id']] ?? 0) * max(0, (int) $r['daysLeft']), StockHealthService::HOLDING_LOOK_BACK_DAYS);

            return ['sku' => (string) $r['sku_code'], 'item' => (string) $r['item'], 'expiry' => CarbonImmutable::parse((string) $r['expiry'])->format('j M Y'),
                'quantity' => (string) $r['quantity'], 'unit' => (string) $r['stock_unit'], 'location' => (string) $r['location'],
                'mayExpire' => $usable >= $have ? null : StockUnitQuantity::format($have - $usable)];
        }, $atRisk['rows']);

        return Inertia::render('Inventory/ExpiryRisk', ['risk' => ['rows' => $rows, 'page' => $atRisk['page'], 'lastPage' => $atRisk['lastPage'], 'total' => $atRisk['total'], 'scopeLabel' => (string) $branch?->name]]);
    }

    public function store(Request $request, string $kind, int $reviewItem, InventoryStockReviewService $service): RedirectResponse
    {
        try {
            $service->acknowledge($request->user(), $kind, $reviewItem, $request->all());
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('inventory.stock-review'));
        }

        return to_route('inventory.stock-review');
    }
}
