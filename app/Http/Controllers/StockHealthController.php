<?php

namespace App\Http\Controllers;

use App\Domain\Organisation\Inventory\Services\InventoryReportExportService;
use App\Domain\Organisation\Inventory\Services\StockHealthService;
use App\Domain\Organisation\Inventory\Services\StockUnitQuantity;
use App\Domain\Shared\Services\ReportCsv;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** STK-33: read-only stock health. The rules live in StockHealthService. */
final class StockHealthController extends Controller
{
    public function index(Request $request, StockHealthService $service): Response
    {
        // Owner, 21 Dec 2026 (card A, prototype "Slow moving"): stock with more than 90 days of stock at the last 90 days'
        // pace, and stock not used at all, most days first. It reads live stock, so it has no period filter.
        $all = $service->page($request->user(), ['days' => StockHealthService::HOLDING_LOOK_BACK_DAYS], ReportCsv::MAX_ROWS);
        $rows = array_values(array_filter($all['rows'], fn (array $r): bool => $r['slow'] || $r['noUse']));
        $lastPage = max(1, (int) ceil(count($rows) / StockHealthService::PER_PAGE));
        $page = min(max(1, (int) $request->integer('page', 1)), $lastPage);
        $slice = array_map(fn (array $r): array => ['item' => $r['itemName'], 'sku' => $r['skuCode'], 'location' => $r['location'], 'onHand' => $r['onHand'], 'unit' => $r['stockUnit'],
            'daily' => rtrim(rtrim(number_format(StockUnitQuantity::scaled((string) $r['used'], true) / 1000 / StockHealthService::HOLDING_LOOK_BACK_DAYS, 1, '.', ''), '0'), '.'), 'days' => $r['daysOnHand']], array_slice($rows, ($page - 1) * StockHealthService::PER_PAGE, StockHealthService::PER_PAGE));

        return Inertia::render('Inventory/StockHealth', [
            'slow' => ['rows' => $slice, 'page' => $page, 'lastPage' => $lastPage, 'total' => count($rows), 'scopeLabel' => $all['branchName'], 'lookBackDays' => StockHealthService::HOLDING_LOOK_BACK_DAYS],
            'canDownload' => InventoryReportExportService::mayDownload($request->user(), 'stock-health'),
        ]);
    }
}
