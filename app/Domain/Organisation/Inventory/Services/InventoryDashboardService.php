<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Inventory build, slice 4 (owner, 18 Dec 2026: "buat la asalkan nampak interactive sikit baru nmpk mcm dashboard
 * professional"): the Reports dashboard from the prototype. Read only. Units are the stock units dispensed in the period
 * at the branches this person works at; sales (RM) are the medicine lines of finalised invoices, shown only to holders of
 * the medicine sales permission (STK-44), and each such opening is audited like the Medicine sales page. Cost is never
 * shown here (Cost & margin keeps it).
 */
final class InventoryDashboardService
{
    public const PERIODS = ['7' => 'Last 7 days', '30' => 'Last 30 days', 'month' => 'This month'];

    /** Days of use behind "days left", as Reorder suggestions. */
    public const USE_DAYS = ReorderSuggestionService::LOOK_BACK_DAYS;

    /** shortcut: the matrix lists at most this many products; page it if the catalogue in use grows past it. */
    public const MATRIX_LIMIT = 300;

    public function __construct(private BranchAccessService $branches, private AuditRecorder $audit) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(User $actor, array $query): array
    {
        abort_unless($actor->is_active && $actor->can('inventory.view.branch'), 403);
        $active = $this->branches->activeBranch($actor);
        abort_unless($active !== null && $active->organisation_id === $actor->organisation_id, 404);
        $organisationId = (int) $actor->organisation_id;
        /** @var Collection<int, Branch> $mine */
        $mine = $this->branches->availableBranches($actor)
            ->filter(fn (Branch $branch): bool => $branch->organisation_id === $organisationId && $this->branches->hasEffectiveAssignment($actor, $branch))
            ->sortBy('name')->values();
        $period = in_array($query['period'] ?? null, array_map('strval', array_keys(self::PERIODS)), true) ? (string) $query['period'] : '30';
        $branchFilter = (string) ($query['branch'] ?? 'all');
        $scope = $branchFilter === 'all' ? $mine : $mine->where('id', (int) $branchFilter)->values();
        if ($scope->isEmpty()) {
            $branchFilter = 'all';
            $scope = $mine;
        }
        $canSales = $actor->can(MedicineSalesReportService::PERMISSION);
        $metric = $canSales && ($query['metric'] ?? null) === 'sales' ? 'sales' : 'units';
        $zone = (string) ($active->timezone ?: config('app.timezone'));
        $today = CarbonImmutable::now($zone)->startOfDay();
        $from = match ($period) {
            '7' => $today->subDays(6),
            'month' => $today->startOfMonth(),
            default => $today->subDays(29),
        };
        $until = $today->addDay();

        $branchIds = array_values($scope->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        $locations = DB::table('inventory_locations')->where('organisation_id', $organisationId)->whereIn('branch_id', $branchIds)
            ->where('type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)->pluck('branch_id', 'id')->map(fn (mixed $id): int => (int) $id)->all();
        $locationIds = array_map('intval', array_keys($locations));

        $dispensed = $locationIds === [] ? collect() : DB::table('stock_movements as m')
            ->where('m.organisation_id', $organisationId)->where('m.movement_type', StockMovement::TYPE_DISPENSE)
            ->whereIn('m.source_location_id', $locationIds)
            ->where('m.occurred_at', '>=', $from->utc()->toDateTimeString())->where('m.occurred_at', '<', $until->utc()->toDateTimeString())
            ->selectRaw("m.inventory_sku_id as sku, m.source_location_id as location, (m.occurred_at at time zone 'UTC' at time zone ?)::date::text as day, SUM(m.quantity)::float as quantity", [$this->zoneName($zone)])
            // Postgres groups by the output alias "day"; stock_movements has no column of that name.
            ->groupBy('m.inventory_sku_id', 'm.source_location_id', 'day')->get();

        $sales = $canSales ? $this->sales($organisationId, $branchIds, $from, $until, $zone) : collect();
        if ($canSales) {
            abort_if($this->audit->record('inventory.dashboard.viewed', null, [
                'period' => $period, 'scope' => $branchFilter === 'all' ? 'all' : 'branch', 'branch_id' => $branchFilter === 'all' ? null : (int) $branchFilter, 'metric' => $metric,
            ], $actor, $active) === null, 503, 'The page could not be recorded, so it was not shown.');
        }

        $onHand = $locationIds === [] ? collect() : DB::table('inventory_stock_balances as b')->join('inventory_batches as batch', 'batch.id', '=', 'b.inventory_batch_id')
            ->where('b.organisation_id', $organisationId)->whereIn('b.inventory_location_id', $locationIds)->where('b.quantity', '>', 0)
            ->groupBy('b.inventory_sku_id', 'b.inventory_location_id')
            ->selectRaw("b.inventory_sku_id as sku, b.inventory_location_id as location, SUM(b.quantity)::float as quantity, MIN(batch.expiry_date) FILTER (WHERE batch.status = 'available' AND batch.expiry_date >= ?)::text as next_expiry", [$today->toDateString()])
            ->get();
        $used = $locationIds === [] ? collect() : DB::table('stock_movements as m')
            ->where('m.organisation_id', $organisationId)->where('m.movement_type', StockMovement::TYPE_DISPENSE)
            ->whereIn('m.source_location_id', $locationIds)->where('m.occurred_at', '>=', $today->subDays(self::USE_DAYS - 1)->utc()->toDateTimeString())
            ->groupBy('m.inventory_sku_id')->selectRaw('m.inventory_sku_id as sku, SUM(m.quantity)::float as quantity')->pluck('quantity', 'sku');
        $expiry = $locationIds === [] ? collect() : DB::table('inventory_stock_balances as b')->join('inventory_batches as batch', 'batch.id', '=', 'b.inventory_batch_id')
            ->where('b.organisation_id', $organisationId)->whereIn('b.inventory_location_id', $locationIds)->where('b.quantity', '>', 0)
            ->where('batch.status', 'available')->where('batch.expiry_date', '>=', $today->toDateString())->where('batch.expiry_date', '<', $today->startOfMonth()->addMonthsNoOverflow(6)->toDateString())
            ->groupBy(DB::raw("to_char(batch.expiry_date, 'YYYY-MM')"))
            ->get([DB::raw("to_char(batch.expiry_date, 'YYYY-MM') as month"), DB::raw('SUM(b.quantity)::float as quantity'), DB::raw('COUNT(DISTINCT b.inventory_sku_id) as skus')]);

        $skuIds = array_values(array_unique([...$dispensed->pluck('sku')->all(), ...$onHand->pluck('sku')->all(), ...$sales->pluck('sku')->all()]));
        $skus = $skuIds === [] ? collect() : DB::table('inventory_skus as s')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->where('s.organisation_id', $organisationId)->whereIn('s.id', $skuIds)->get(['s.id', 's.sku_code', 's.stock_unit', 'i.generic_name'])->keyBy('id');

        return [
            'filters' => ['period' => $period, 'branch' => $branchFilter, 'metric' => $metric],
            'periods' => array_map(fn (string $key, string $label): array => ['value' => (string) $key, 'label' => $label], array_map('strval', array_keys(self::PERIODS)), array_values(self::PERIODS)),
            'branches' => array_values($mine->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])->all()),
            'scopeBranches' => array_values($scope->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])->all()),
            'canSales' => $canSales,
            'range' => ['from' => $from->toDateString(), 'to' => $today->toDateString()],
            'days' => $this->days($from, $today, $dispensed, $sales),
            'expiry' => $this->expiryMonths($today, $expiry),
            'products' => $this->products($skus, $locations, $dispensed, $sales, $onHand, $used),
            'bills' => $canSales ? $sales->pluck('invoice')->unique()->count() : null,
        ];
    }

    /** Postgres time zone names are plain identifiers; anything else falls back to UTC so it never reaches SQL. */
    private function zoneName(string $zone): string
    {
        return preg_match('/^[A-Za-z_]+(\/[A-Za-z_+\-]+)*$/', $zone) === 1 ? $zone : 'UTC';
    }

    /**
     * Medicine lines of invoices finalised in the period and still finalised, with the SKU their dispensing used and the
     * local day, as STK-44 counts them (an item inside a package at its share).
     *
     * @param  list<int>  $branchIds
     * @return Collection<int, \stdClass>
     */
    private function sales(int $organisationId, array $branchIds, CarbonImmutable $from, CarbonImmutable $until, string $zone): Collection
    {
        if ($branchIds === []) {
            return collect();
        }
        $sku = DB::table('dispensary_item_batch_allocations as a')->join('stock_movements as m', 'm.dispensary_item_batch_allocation_id', '=', 'a.id')
            ->where('m.movement_type', StockMovement::TYPE_DISPENSE)->whereColumn('a.dispensary_item_id', 'l.dispensary_item_id')->selectRaw('MIN(m.inventory_sku_id)');

        return DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->where('l.organisation_id', $organisationId)->where('i.organisation_id', $organisationId)
            ->where('l.line_type', 'medicine')->where('i.status', 'finalized')->whereIn('i.branch_id', $branchIds)->whereNotNull('l.dispensary_item_id')
            ->where('i.finalized_at', '>=', $from->utc()->toDateTimeString())->where('i.finalized_at', '<', $until->utc()->toDateTimeString())
            ->selectRaw("l.invoice_id as invoice, i.branch_id as branch, coalesce(l.package_share_sen, l.line_total_sen) as sen, (i.finalized_at at time zone 'UTC' at time zone ?)::date::text as day", [$this->zoneName($zone)])
            ->addSelect(['sku' => $sku])->get()
            ->filter(fn (object $row): bool => $row->sku !== null);
    }

    /**
     * @param  Collection<int, \stdClass>  $dispensed
     * @param  Collection<int, \stdClass>  $sales
     * @return list<array{date: string, units: float, sen: int}>
     */
    private function days(CarbonImmutable $from, CarbonImmutable $to, Collection $dispensed, Collection $sales): array
    {
        $units = $dispensed->groupBy('day')->map(fn (Collection $rows): float => (float) $rows->sum('quantity'));
        $sen = $sales->groupBy('day')->map(fn (Collection $rows): int => (int) $rows->sum('sen'));
        $days = [];
        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $key = $day->toDateString();
            $days[] = ['date' => $key, 'units' => round($units->get($key, 0.0), 3), 'sen' => $sen->get($key, 0)];
        }

        return $days;
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return list<array{month: string, units: float, skus: int}>
     */
    private function expiryMonths(CarbonImmutable $today, Collection $rows): array
    {
        $byMonth = $rows->keyBy('month');
        $months = [];
        for ($i = 0; $i < 6; $i++) {
            $month = $today->startOfMonth()->addMonthsNoOverflow($i)->format('Y-m');
            $months[] = ['month' => $month, 'units' => round((float) ($byMonth->get($month)->quantity ?? 0), 3), 'skus' => (int) ($byMonth->get($month)->skus ?? 0)];
        }

        return $months;
    }

    /**
     * One row per SKU with stock or use: dispensed per branch and in total, sales, on hand per branch, days left on the
     * last 90 days' use, and the first expiry.
     *
     * @param  Collection<int|string, \stdClass>  $skus
     * @param  array<int, int>  $locations  location id => branch id
     * @param  Collection<int, \stdClass>  $dispensed
     * @param  Collection<int, \stdClass>  $sales
     * @param  Collection<int, \stdClass>  $onHand
     * @param  Collection<int|string, mixed>  $used
     * @return list<array<string, mixed>>
     */
    private function products(Collection $skus, array $locations, Collection $dispensed, Collection $sales, Collection $onHand, Collection $used): array
    {
        /** @var array<int, array{code: string, name: string, unit: string, units: float, sen: int, unitsByBranch: array<string, float>, onHand: float, onHandByBranch: array<string, float>, nextExpiry: ?string, daysLeft: ?int}> $rows */
        $rows = [];
        foreach ($skus as $id => $sku) {
            $rows[(int) $id] = ['code' => (string) $sku->sku_code, 'name' => (string) $sku->generic_name, 'unit' => (string) $sku->stock_unit,
                'units' => 0.0, 'sen' => 0, 'unitsByBranch' => [], 'onHand' => 0.0, 'onHandByBranch' => [], 'nextExpiry' => null, 'daysLeft' => null];
        }
        foreach ($dispensed as $row) {
            if (! isset($rows[(int) $row->sku])) {
                continue;
            }
            $branch = (string) ($locations[(int) $row->location] ?? 0);
            $rows[(int) $row->sku]['units'] += (float) $row->quantity;
            $rows[(int) $row->sku]['unitsByBranch'][$branch] = ($rows[(int) $row->sku]['unitsByBranch'][$branch] ?? 0) + (float) $row->quantity;
        }
        foreach ($sales as $row) {
            if (! isset($rows[(int) $row->sku])) {
                continue;
            }
            $rows[(int) $row->sku]['sen'] += (int) $row->sen;
        }
        foreach ($onHand as $row) {
            if (! isset($rows[(int) $row->sku])) {
                continue;
            }
            $branch = (string) ($locations[(int) $row->location] ?? 0);
            $rows[(int) $row->sku]['onHand'] += (float) $row->quantity;
            $rows[(int) $row->sku]['onHandByBranch'][$branch] = ($rows[(int) $row->sku]['onHandByBranch'][$branch] ?? 0) + (float) $row->quantity;
            if ($row->next_expiry !== null && ($rows[(int) $row->sku]['nextExpiry'] === null || $row->next_expiry < $rows[(int) $row->sku]['nextExpiry'])) {
                $rows[(int) $row->sku]['nextExpiry'] = (string) $row->next_expiry;
            }
        }
        foreach ($rows as $id => $row) {
            $perDay = (float) $used->get($id, 0) / self::USE_DAYS;
            $rows[$id]['daysLeft'] = $perDay > 0 ? (int) floor($row['onHand'] / $perDay) : null;
            $rows[$id]['units'] = round($row['units'], 3);
            $rows[$id]['onHand'] = round($row['onHand'], 3);
        }
        usort($rows, fn (array $a, array $b): int => [$b['units'], $b['sen'], $a['name']] <=> [$a['units'], $a['sen'], $b['name']]);

        return array_slice($rows, 0, self::MATRIX_LIMIT);
    }
}
