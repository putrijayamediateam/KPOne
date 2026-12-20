<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Shared\Services\ReportCsv;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * CSV downloads, second batch (owner, 15 Dec 2026, "Reuse, CSV only"): Stock value, Medicine sales, Not moving, Purchase
 * orders and Stock count results. Each file holds what its page shows, with the page's own filters, built by the page's
 * own service, so its permission and branch rules apply unchanged. On top, the Live stock download permission. Nothing is
 * kept on the server; one audit row with the filters and the row count, never the data.
 */
final class InventoryReportExportService
{
    public const KINDS = ['stock-value', 'medicine-sales', 'stock-health', 'purchase-orders', 'count-results'];

    /** The page permission each download needs on top of the export permission. */
    private const PAGE_PERMISSION = [
        'stock-value' => StockValuationReportService::PERMISSION,
        'medicine-sales' => MedicineSalesReportService::PERMISSION,
        'stock-health' => 'inventory.view.branch',
        'purchase-orders' => 'inventory.view.branch',
        'count-results' => 'inventory.view.branch',
    ];

    public function __construct(private BranchAccessService $branches, private AuditRecorder $audit) {}

    public static function mayDownload(User $actor, string $kind): bool
    {
        return $actor->is_active && $actor->can(InventoryDirectoryService::STOCK_EXPORT_PERMISSION) && $actor->can(self::PAGE_PERMISSION[$kind]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{filename: string, csv: string}
     */
    public function csv(User $actor, string $kind, array $query): array
    {
        abort_unless(in_array($kind, self::KINDS, true), 404);
        abort_unless(self::mayDownload($actor, $kind), 403);
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id && $this->branches->hasEffectiveAssignment($actor, $branch), 404);

        return DB::transaction(function () use ($actor, $kind, $query, $branch): array {
            [$headings, $rows, $title, $filters] = match ($kind) {
                'stock-value' => $this->stockValue($actor, $branch, $query),
                'medicine-sales' => $this->medicineSales($actor, $branch, $query),
                'stock-health' => $this->stockHealth($actor, $query),
                'purchase-orders' => $this->purchaseOrders($actor, $branch),
                'count-results' => $this->countResults($actor, $branch),
            };
            $csv = ReportCsv::encode($headings, $rows, [[$title], ['Branch', $branch->name], ['As at', CarbonImmutable::now($branch->timezone)->format('j M Y, g:i A')]]);
            $this->audit->record('inventory.'.str_replace('-', '_', $kind).'.exported', null, ['row_count' => count($rows), ...$filters], $actor, $branch);

            return ['filename' => $kind.'-'.Str::slug($branch->name).'-'.CarbonImmutable::now($branch->timezone)->format('Y-m-d').'.csv', 'csv' => $csv];
        });
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{0: list<string>, 1: list<list<string>>, 2: string, 3: array<string, mixed>}
     */
    private function stockValue(User $actor, Branch $branch, array $query): array
    {
        $report = app(StockValuationReportService::class)->report($actor, $branch, array_intersect_key($query, array_flip(['branch', 'from', 'to'])));
        $rows = array_values(array_map(fn (array $r): array => [
            (string) $r['medicine'], (string) $r['sku'], (string) $r['group'], (string) $r['quantity'], (string) $r['unit'], (string) $r['uncostedQuantity'],
            ReportCsv::money((int) round($r['averageMilliSen'] / 1000)), ReportCsv::money((int) $r['valueSen']), $r['includesEstimate'] ? 'Yes' : 'No',
            $r['priceSen'] === null ? '' : ReportCsv::money((int) $r['priceSen']), $r['marginPercent'] === null ? '' : (string) $r['marginPercent'],
        ], $report['stock']));

        return [['Medicine', 'SKU', 'Group', 'Quantity', 'Unit', 'Quantity without cost', 'Average cost (RM)', 'Value (RM)', 'Includes an estimate', 'Self-pay price (RM)', 'Margin (%)'],
            $rows, 'Stock value ('.$report['scopeLabel'].', to '.$report['periodEnd'].'). '.$report['banner'], $report['filters']];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{0: list<string>, 1: list<list<string>>, 2: string, 3: array<string, mixed>}
     */
    private function medicineSales(User $actor, Branch $branch, array $query): array
    {
        // Every medicine of the month, not only the page's top 25; one past the limit so a list too long is refused.
        $report = app(MedicineSalesReportService::class)->report($actor, $branch, array_intersect_key($query, array_flip(['month', 'branch', 'rank', 'from', 'to'])), ReportCsv::MAX_ROWS + 1);
        $rows = array_values(array_map(fn (array $r): array => [
            (string) $r['medicine'], (string) $r['code'], implode('; ', array_map(fn (array $u): string => $u['quantity'].' '.$u['unit'], $r['units'])),
            ReportCsv::money((int) $r['salesSen']), $r['costSen'] === null ? '' : ReportCsv::money((int) $r['costSen']),
            $r['profitSen'] === null ? '' : ReportCsv::money((int) $r['profitSen']), $r['marginPercent'] === null ? '' : (string) $r['marginPercent'],
            $r['costComplete'] ? ($r['estimate'] ? 'Includes an estimate' : 'Complete') : 'Not complete', (string) $r['belowLines'], (string) $r['freeLines'],
        ], $report['rows']));

        return [['Medicine', 'Code', 'Quantity sold', 'Sales (RM)', 'Cost (RM)', 'Profit (RM)', 'Margin (%)', 'Cost', 'Lines below cost', 'Free lines'],
            $rows, 'Medicine sales ('.$report['scopeLabel'].', '.$report['filters']['from'].' to '.$report['filters']['to'].'). '.$report['banner'], $report['filters']];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{0: list<string>, 1: list<list<string>>, 2: string, 3: array<string, mixed>}
     */
    private function stockHealth(User $actor, array $query): array
    {
        $page = app(StockHealthService::class)->page($actor, [...array_intersect_key($query, array_flip(['days', 'q', 'show', 'move'])), 'page' => 1], ReportCsv::MAX_ROWS + 1);
        $rows = array_values(array_map(fn (array $r): array => [
            (string) $r['itemName'], (string) $r['skuCode'], (string) $r['location'], (string) $r['onHand'], (string) $r['usable'], (string) $r['stockUnit'],
            (string) $r['used'], $r['daysOnHand'] === null ? '' : (string) $r['daysOnHand'], $r['noUse'] ? 'Yes' : 'No', $r['slow'] ? 'Yes' : 'No',
            ucfirst((string) ($r['movement'] ?? '')), (string) $r['expired'], (string) ($r['expiryLossPercent'] ?? ''),
        ], $page['rows']));
        $filters = $page['filters'];

        return [['Medicine', 'SKU', 'Place', 'On hand', 'Usable', 'Unit', 'Used in the period', 'Days on hand', 'Not used', 'Over the holding limit', 'Moving', 'Expired', 'Expiry loss (%)'],
            $rows, 'Not moving (last '.$filters['days'].' days)', ['days' => $filters['days'], 'search' => $filters['q'] !== '', 'show' => $filters['show'], 'move' => $filters['move']]];
    }

    /** @return array{0: list<string>, 1: list<list<string>>, 2: string, 3: array<string, mixed>} */
    private function purchaseOrders(User $actor, Branch $branch): array
    {
        $directory = app(InventoryOperationsDirectoryService::class)->directory($actor);
        // The page shows an estimate only to cost holders (estimate is null for everyone else), and so does the file.
        $withCost = false;
        foreach ($directory['purchaseOrders'] as $po) {
            $withCost = $withCost || $po['estimate'] !== null;
        }
        $rows = [];
        foreach ($directory['purchaseOrders'] as $po) {
            foreach ($po['lines'] as $line) {
                $rows[] = [
                    (string) $po['number'], ucfirst(str_replace('_', ' ', (string) $po['status'])), (string) $po['supplier'], (string) $po['destination'],
                    CarbonImmutable::parse((string) $po['createdAt'], 'UTC')->setTimezone($branch->timezone)->format('Y-m-d'),
                    (string) $line['item'], (string) $line['sku'], (string) $line['orderedQuantity'], (string) $line['receivedQuantity'], (string) $line['outstandingQuantity'], (string) $line['stockUnit'],
                    ...($withCost ? [array_key_exists('estimatedLineSen', $line) && $line['estimatedLineSen'] !== null ? ReportCsv::money((int) $line['estimatedLineSen']) : ''] : []),
                ];
            }
        }

        return [['PO number', 'Status', 'Supplier', 'Deliver to', 'Created on', 'Medicine', 'SKU', 'Ordered', 'Received', 'Still to come', 'Unit', ...($withCost ? ['Estimated line (RM)'] : [])],
            $rows, 'Purchase orders (the 50 newest, as on the page)', ['orders' => count($directory['purchaseOrders'])]];
    }

    /**
     * Finished counts only: a count still waiting stays blind (STK-23), so no expected or counted quantity of one leaves.
     *
     * @return array{0: list<string>, 1: list<list<string>>, 2: string, 3: array<string, mixed>}
     */
    private function countResults(User $actor, Branch $branch): array
    {
        $latest = DB::table('inventory_governed_actions')->select('case_id')->selectRaw('MAX(lock_version) as version')->groupBy('case_id');
        $counted = DB::table('inventory_governed_actions')->whereIn('action', ['counted', 'recounted'])->select('case_id')->selectRaw('MAX(lock_version) as version')->groupBy('case_id');
        $cases = DB::table('inventory_governed_cases as c')->joinSub($latest, 'latest', 'latest.case_id', '=', 'c.id')
            ->join('inventory_governed_actions as a', fn ($j) => $j->on('a.case_id', '=', 'c.id')->on('a.lock_version', '=', 'latest.version'))
            ->leftJoinSub($counted, 'cv', 'cv.case_id', '=', 'c.id')
            ->leftJoin('inventory_governed_actions as ca', fn ($j) => $j->on('ca.case_id', '=', 'c.id')->on('ca.lock_version', '=', 'cv.version'))
            ->join('inventory_skus as s', 's.id', '=', 'c.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->join('inventory_batches as b', 'b.id', '=', 'c.inventory_batch_id')->join('inventory_locations as l', 'l.id', '=', 'c.inventory_location_id')
            ->where('c.organisation_id', $actor->organisation_id)->where('c.branch_id', $branch->id)->where('c.kind', 'count')
            ->whereIn('a.state', ['posted', 'closed_zero'])
            ->orderByDesc('a.created_at')->orderByDesc('c.id')->limit(ReportCsv::MAX_ROWS + 1)
            ->get(['c.created_at as opened', 'a.created_at as finished', 'a.state', 's.sku_code', 'i.generic_name as item', 'b.batch_number', 'l.name as location', 'c.base_unit', 'c.expected_quantity', 'ca.quantity as counted']);
        $local = fn (mixed $at): string => CarbonImmutable::parse((string) $at, 'UTC')->setTimezone($branch->timezone)->format('Y-m-d H:i');
        $rows = array_values($cases->map(function (object $c) use ($local): array {
            $difference = $c->counted === null ? '' : StockUnitQuantity::format(StockUnitQuantity::scaled((string) $c->counted, true) - StockUnitQuantity::scaled((string) $c->expected_quantity, true));

            return [$local($c->opened), $local($c->finished), (string) $c->item, (string) $c->sku_code, (string) $c->batch_number, (string) $c->location,
                (string) $c->expected_quantity, (string) ($c->counted ?? ''), $difference, (string) $c->base_unit, $c->state === 'posted' ? 'Difference posted' : 'No difference'];
        })->all());

        return [['Opened', 'Finished', 'Medicine', 'SKU', 'Batch', 'Place', 'Expected', 'Counted', 'Difference', 'Unit', 'Result'],
            $rows, 'Stock count results (finished counts)', []];
    }
}
