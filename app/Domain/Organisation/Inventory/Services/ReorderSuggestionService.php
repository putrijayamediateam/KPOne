<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Agents\Proposals\ProposalInbox;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * STK-16: read-only reorder suggestions for the active branch. It writes nothing.
 *
 * A row is every SKU and location that Stock review lists as low stock (usable quantity at or below a positive
 * reorder level). Suggested = target − on hand − on order − incoming + average daily use × lead time, where the
 * target is the maximum when one is set (STK-30, order up to max) and otherwise the reorder level, floored at zero, then rounded up to whole packs and at least the preferred supplier's minimum order. All
 * arithmetic is in exact thousandths of the SKU's base stock unit, as STK-1 requires.
 */
final class ReorderSuggestionService
{
    /** Owner, 16 Dec 2026: every inventory page uses the same 90-day average use as the 90-day holding limit (STK-63). */
    public const LOOK_BACK_DAYS = 90;

    /** STK-43: the "sold" windows, in branch-local days ending today; all inside the look-back. */
    public const SOLD_WINDOWS = [7, 14, 30];

    public const PER_PAGE = 25;

    /** Menu 3 (owner pick C, 15 Dec 2026): "stock to keep" choices in days, on top of the reorder level rule. */
    public const KEEP_DAYS = [30, 60, 90];

    /** Prototype parity (owner, 22 Dec 2026): "All branches together" covers the next 14 days of use. */
    public const ALL_BRANCHES_COVER_DAYS = 14;

    /** Orders that are still expected to arrive. */
    private const OPEN_ORDER_STATUSES = ['approved', 'partially_received'];

    /** @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function page(User $actor, array $input): array
    {
        $actor = $actor->fresh()?->load(['roles.permissions', 'permissions']);
        abort_unless($actor && $actor->is_active && $actor->can('inventory.view.branch'), 403);
        $branches = app(BranchAccessService::class);
        $branch = $branches->activeBranch($actor);
        abort_unless($branch && $branches->hasEffectiveAssignment($actor, $branch), 403);
        $data = Validator::make($input, [
            'q' => ['nullable', 'string', 'max:100'],
            'need' => ['nullable', 'in:all,order'],
            'keep' => ['nullable', 'integer', 'in:'.implode(',', self::KEEP_DAYS)],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'scope' => ['nullable', 'in:all,branch'],
        ])->validate();
        $cost = $actor->can(SupplierTermsService::COST_PERMISSION);
        $keep = isset($data['keep']) ? (int) $data['keep'] : null;
        $organisationId = (int) $actor->organisation_id;

        $needle = filled($data['q'] ?? null) ? '%'.addcslashes((string) $data['q'], '%_\\').'%' : null;
        // Prototype parity (owner, 22 Dec 2026): people who buy (PO create, organisation-wide) see one order for all branches
        // together, delivered to the Central store, because branches never buy (owner, 17 Dec 2026).
        $canOrder = $actor->can(ProcurementService::CREATE_PERMISSION);
        $all = $canOrder && ($data['scope'] ?? 'all') === 'all';
        if ($all) {
            [$low, $onOrder, $incoming, $used, $sold, $holdingUsed] = $this->allBranches($actor, $branch, $needle);
            $skuIds = array_values(array_unique(array_map(fn (\stdClass $row): int => (int) $row->sku_id, $low)));
        } else {
            /** @var list<\stdClass> $low */
            $low = app(InventoryStockReviewService::class)->lowStockQuery($actor, $branch)
                ->when($needle, fn ($query) => $query->where(fn ($match) => $match->where('s.sku_code', 'ilike', $needle)->orWhere('i.generic_name', 'ilike', $needle)->orWhere('l.name', 'ilike', $needle)))
                ->addSelect(['s.public_id as sku_public_id', 'l.public_id as location_public_id', 'r.max_level'])
                ->orderBy('s.sku_code')->orderBy('l.name')->orderBy('l.id')
                ->get()->all();

            $locationIds = array_values(array_unique(array_map(fn (\stdClass $row): int => (int) $row->location_id, $low)));
            $skuIds = array_values(array_unique(array_map(fn (\stdClass $row): int => (int) $row->sku_id, $low)));
            $onOrder = $this->onOrder($organisationId, $locationIds, $skuIds);
            $incoming = $this->incoming($organisationId, $locationIds, $skuIds);
            // STK-43: the same query and clock reading also give what was sold (dispensed) in the last 7, 14 and 30 days.
            [$used, $sold] = $this->used($organisationId, $branch->timezone, $locationIds, $skuIds);
            // STK-63: the 90-day pace for the holding-limit warning (the suggestion itself still uses the 30-day average).
            $holdingUsed = app(StockHealthService::class)->used($organisationId, StockHealthService::holdingSince($branch->timezone), $locationIds);
        }
        $terms = $this->preferredTerms($organisationId, $skuIds);

        $rows = [];
        foreach ($low as $row) {
            $key = $row->location_id.':'.$row->sku_id;
            $level = StockUnitQuantity::scaled((string) $row->reorder_level, true);
            // STK-30: a row still appears only at or below its reorder level; then it is filled up to the maximum.
            $max = $row->max_level === null ? null : StockUnitQuantity::scaled((string) $row->max_level, true);
            $onHand = StockUnitQuantity::scaled((string) $row->quantity, true);
            $ordered = $onOrder[$key] ?? 0;
            $coming = $incoming[$key] ?? 0;
            $usedMilli = $used[$key] ?? 0;
            $term = $terms[(int) $row->sku_id] ?? null;
            $lead = $term === null ? 0 : (int) $term->lead_time_days;
            // Average daily use × lead time (all branches together: the next 14 days), rounded up to the next thousandth.
            $coverDays = $all ? self::ALL_BRANCHES_COVER_DAYS : $lead;
            $cover = intdiv($usedMilli * $coverDays + self::LOOK_BACK_DAYS - 1, self::LOOK_BACK_DAYS);
            // Menu 3: with "stock to keep", the target is at least that many days of the 30-day average use.
            $target = $max ?? $level;
            if ($keep !== null) {
                $target = max($target, intdiv($usedMilli * $keep + self::LOOK_BACK_DAYS - 1, self::LOOK_BACK_DAYS));
            }
            $need = max(0, $target - $onHand - $ordered - $coming + $cover);

            $packs = null;
            $suggested = 0;
            $packQuantity = null;
            if ($need > 0 && $term !== null) {
                $packQuantity = StockUnitQuantity::scaled((string) $term->pack_quantity);
                $packs = max(intdiv($need + $packQuantity - 1, $packQuantity), (int) ($term->minimum_order_packs ?? 1));
                $suggested = $packs * $packQuantity;
            } elseif ($need > 0) {
                // No preferred supplier: whole stock units only.
                $suggested = intdiv($need + 999, 1000) * 1000;
            }
            if (($data['need'] ?? 'order') === 'order' && $suggested === 0) {
                continue;
            }
            $priceSen = $term?->pack_price_sen;
            // STK-63: days of stock once this order and everything already on its way have arrived; none when unused.
            $holdingDays = $suggested === 0 ? null : StockHealthService::holdingDaysOf($onHand + $ordered + $coming + $suggested, $holdingUsed[$key] ?? 0);
            $rows[] = [
                'key' => $key,
                'skuCode' => $row->sku_code,
                'skuPublicId' => $row->sku_public_id,
                // STK-18: "Request these" sends the row to a purchase request for this location.
                'locationPublicId' => $row->location_public_id,
                'itemName' => $row->item,
                'location' => $row->location,
                'stockUnit' => $row->stock_unit,
                'reorderLevel' => StockUnitQuantity::format($level),
                'maxLevel' => $max === null ? null : StockUnitQuantity::format($max),
                'onHand' => StockUnitQuantity::format($onHand),
                'onOrder' => StockUnitQuantity::format($ordered),
                'incoming' => StockUnitQuantity::format($coming),
                'averageDailyUse' => StockUnitQuantity::format(intdiv($usedMilli + self::LOOK_BACK_DAYS - 1, self::LOOK_BACK_DAYS)),
                // STK-43 (owner decision 26): quantity dispensed from this location (consultation and OTC), shown only.
                ...array_combine(array_map(fn (int $days): string => 'sold'.$days, self::SOLD_WINDOWS),
                    array_map(fn (int $days): ?string => isset($sold[$key][$days]) ? StockUnitQuantity::format($sold[$key][$days]) : null, self::SOLD_WINDOWS)),
                'supplier' => $term === null ? null : [
                    'name' => $term->supplier_name,
                    'leadTimeDays' => $lead,
                    'packDescription' => $term->pack_description,
                    'packQuantity' => (string) $term->pack_quantity,
                    'minimumOrderPacks' => $term->minimum_order_packs === null ? null : (int) $term->minimum_order_packs,
                ],
                'suggestedPacks' => $packs,
                'suggestedQuantity' => StockUnitQuantity::format($suggested),
                // "Covered by orders" only when something is actually on its way; otherwise the level is simply met.
                'coveredByOrders' => $suggested === 0 && $ordered + $coming > 0,
                // STK-63: a warning only; the suggested quantity is not cut. "unused" means no use in the last 90 days.
                'holdingDaysAfterOrder' => $holdingDays,
                'holding' => $suggested === 0 ? null : match (true) {
                    $holdingDays === null => 'unused',
                    $holdingDays > StockHealthService::HOLDING_DAYS => 'over',
                    default => 'within',
                },
                // Cost never leaves the server for someone without the cost permission.
                ...($cost ? ['estimateSen' => ($packs === null || $priceSen === null) ? null : $packs * (int) $priceSen] : []),
            ];
        }

        $total = count($rows);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min((int) ($data['page'] ?? 1), $lastPage);

        return [
            'branchName' => $branch->name,
            'allBranches' => $all,
            // Prototype parity (owner, 22 Dec 2026): the agent's pending restock suggestions, as a store request card.
            'agentRestock' => app(ProposalInbox::class)->restockCard($actor, $branch),
            'coverDays' => self::ALL_BRANCHES_COVER_DAYS,
            'canSeeCost' => $cost, 'canRequest' => $actor->can(PurchaseRequestService::CREATE),
            // Menu 3: ticked rows may also go to a quote round or a purchase order (both need PO create) or a transfer request.
            'canOrder' => $canOrder,
            'canTransfer' => $actor->can(StockRequestService::CREATE_PERMISSION),
            'keepDays' => self::KEEP_DAYS,
            'lookBackDays' => self::LOOK_BACK_DAYS,
            'holdingDays' => StockHealthService::HOLDING_DAYS,
            'filters' => ['q' => $data['q'] ?? '', 'need' => $data['need'] ?? 'order', 'keep' => $keep],
            'rows' => array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'page' => $page,
            'lastPage' => $lastPage,
            'total' => $total,
            // Owner, 18 Dec 2026 (prototype): the weekly purchase budget bar, only for cost holders.
            'budget' => $cost ? app(InventoryPlanningSettingsService::class)->budget($actor, $branch->timezone) : null,
        ];
    }

    /**
     * "All branches together": one row per SKU that has a reorder level anywhere, its levels, stock, orders and use summed over
     * every active location (each branch and the Central store), ordered into the first Central store location. The maps come
     * back keyed by that Central store location, so page() computes them exactly like a branch row.
     *
     * @return array{0: list<\stdClass>, 1: array<string,int>, 2: array<string,int>, 3: array<string,int>, 4: array<string, array<int,int>>, 5: array<string,int>}
     */
    private function allBranches(User $actor, Branch $branch, ?string $needle): array
    {
        $organisationId = (int) $actor->organisation_id;
        $store = InventoryLocation::query()->where('organisation_id', $organisationId)->whereNull('branch_id')->where('is_active', true)
            ->where('type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)->orderBy('name')->orderBy('id')->first();
        $locationIds = DB::table('inventory_locations')->where('organisation_id', $organisationId)->where('is_active', true)
            ->where('type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        $locationIds = array_values($locationIds);
        // shortcut: usable stock uses the active branch's safety holds only (holds are per branch); a hold at another branch still counts as stock.
        $totals = DB::table('inventory_stock_balances as balance')
            ->joinSub(app(InventoryBatchEligibility::class)->query($organisationId, $branch), 'e', fn ($j) => $j->on('e.id', '=', 'balance.inventory_batch_id')->on('e.organisation_id', '=', 'balance.organisation_id'))
            ->where('balance.organisation_id', $organisationId)->whereIn('balance.inventory_location_id', $locationIds)
            ->groupBy('balance.inventory_sku_id')
            ->selectRaw('balance.inventory_sku_id, SUM(CASE WHEN e.eligibility_reason IS NULL THEN balance.quantity ELSE 0 END) as eligible');
        $low = DB::table('inventory_reorder_levels as r')
            ->join('inventory_skus as s', 's.id', '=', 'r.inventory_sku_id')
            ->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->leftJoinSub($totals, 't', 't.inventory_sku_id', '=', 's.id')
            ->where('r.organisation_id', $organisationId)->where('s.organisation_id', $organisationId)->where('i.organisation_id', $organisationId)
            ->whereIn('r.inventory_location_id', $locationIds)->where('s.is_active', true)->where('i.is_active', true)->where('r.reorder_level', '>', 0)
            ->when($needle, fn ($query) => $query->where(fn ($match) => $match->where('s.sku_code', 'ilike', $needle)->orWhere('i.generic_name', 'ilike', $needle)))
            ->groupBy('s.id', 's.sku_code', 's.public_id', 'i.generic_name', 's.stock_unit', 't.eligible')
            ->havingRaw('COALESCE(t.eligible, 0) <= SUM(r.reorder_level)')
            ->orderBy('s.sku_code')
            ->selectRaw('s.id as sku_id, s.sku_code, s.public_id as sku_public_id, i.generic_name as item, s.stock_unit, SUM(r.reorder_level)::text as reorder_level, NULL::text as max_level, COALESCE(t.eligible, 0)::text as quantity')
            ->get()->values()->all();
        $low = array_values($low);
        $central = $store === null ? 0 : (int) $store->id;
        foreach ($low as $row) {
            $row->location_id = $central;
            $row->location = $store === null ? 'Central store' : $store->name;
            $row->location_public_id = $store?->public_id;
        }
        $skuIds = array_values(array_map(fn (\stdClass $row): int => (int) $row->sku_id, $low));
        $bySku = function (array $keyed) use ($central): array {
            $summed = [];
            foreach ($keyed as $key => $value) {
                $sku = (int) explode(':', (string) $key)[1];
                $summed[$central.':'.$sku] = ($summed[$central.':'.$sku] ?? 0) + (int) $value;
            }

            return $summed;
        };
        [$used, $sold] = $this->used($organisationId, $branch->timezone, $locationIds, $skuIds);
        $soldBySku = [];
        foreach ($sold as $key => $windows) {
            $sku = $central.':'.explode(':', (string) $key)[1];
            foreach ($windows as $days => $milli) {
                $soldBySku[$sku][$days] = ($soldBySku[$sku][$days] ?? 0) + $milli;
            }
        }

        return [
            $low,
            $bySku($this->onOrder($organisationId, $locationIds, $skuIds)),
            // Transfers between our own locations move stock already counted, so nothing is incoming from outside.
            [],
            $bySku($used),
            $soldBySku,
            $bySku(app(StockHealthService::class)->used($organisationId, StockHealthService::holdingSince($branch->timezone), $locationIds)),
        ];
    }

    /** Quantity still to arrive on approved or partly received purchase orders, per destination location and SKU.
     *
     * @param  list<int>  $locationIds
     * @param  list<int>  $skuIds
     * @return array<string,int>
     */
    public function onOrder(int $organisationId, array $locationIds, array $skuIds): array
    {
        if ($locationIds === []) {
            return [];
        }

        return $this->keyed(DB::table('inventory_purchase_order_lines as line')
            ->join('inventory_purchase_orders as po', fn ($join) => $join->on('po.id', '=', 'line.purchase_order_id')->on('po.organisation_id', '=', 'line.organisation_id'))
            ->where('line.organisation_id', $organisationId)
            ->whereIn('po.status', self::OPEN_ORDER_STATUSES)
            ->whereIn('po.destination_location_id', $locationIds)->whereIn('line.inventory_sku_id', $skuIds)
            ->whereColumn('line.received_quantity', '<', 'line.ordered_quantity')
            ->groupBy('po.destination_location_id', 'line.inventory_sku_id')
            ->selectRaw('po.destination_location_id as location_id, line.inventory_sku_id as sku_id, SUM(line.ordered_quantity - line.received_quantity)::text as quantity')
            ->get()->all());
    }

    /** Approved or dispatched two-stage transfers into the location that have not been received yet.
     *
     * @param  list<int>  $locationIds
     * @param  list<int>  $skuIds
     * @return array<string,int>
     */
    public function incoming(int $organisationId, array $locationIds, array $skuIds): array
    {
        if ($locationIds === []) {
            return [];
        }

        return $this->keyed(DB::table('inventory_stock_request_lines as line')
            ->join('inventory_stock_requests as request', fn ($join) => $join->on('request.id', '=', 'line.stock_request_id')->on('request.organisation_id', '=', 'line.organisation_id'))
            ->where('line.organisation_id', $organisationId)
            ->whereIn('request.status', ['approved', 'dispatched'])
            ->whereIn('request.destination_location_id', $locationIds)->whereIn('line.inventory_sku_id', $skuIds)
            ->groupBy('request.destination_location_id', 'line.inventory_sku_id')
            ->selectRaw("request.destination_location_id as location_id, line.inventory_sku_id as sku_id, SUM(CASE WHEN request.status = 'dispatched' THEN COALESCE(line.dispatched_quantity, 0) ELSE line.requested_quantity END)::text as quantity")
            ->get()->all());
    }

    /** Dispensed plus unreversed treatment-room usage out of each location over the look-back window, and (STK-43) what
     * was dispensed in each of the "sold" windows, from the same dispense query and the same clock reading. Public so the
     * STK-47 central store page uses this same 30-day rate for its cover weeks.
     *
     * @param  list<int>  $locationIds
     * @param  list<int>  $skuIds
     * @return array{0: array<string,int>, 1: array<string, array<int,int>>} used, and sold by window (days => thousandths)
     */
    public function used(int $organisationId, string $timezone, array $locationIds, array $skuIds): array
    {
        if ($locationIds === []) {
            return [[], []];
        }
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $since = $today->subDays(self::LOOK_BACK_DAYS - 1)->utc()->format('Y-m-d H:i:sP');
        $sums = [];
        $bindings = [];
        foreach (self::SOLD_WINDOWS as $days) {
            $sums[] = "COALESCE(SUM(m.quantity) FILTER (WHERE m.occurred_at >= ?), 0)::text as sold_{$days}";
            $bindings[] = $today->subDays($days - 1)->utc()->format('Y-m-d H:i:sP');
        }
        $rows = DB::table('stock_movements as m')
            ->where('m.organisation_id', $organisationId)->where('m.movement_type', StockMovement::TYPE_DISPENSE)
            ->whereIn('m.source_location_id', $locationIds)->whereIn('m.inventory_sku_id', $skuIds)
            ->where('m.occurred_at', '>=', $since)
            ->groupBy('m.source_location_id', 'm.inventory_sku_id')
            ->selectRaw('m.source_location_id as location_id, m.inventory_sku_id as sku_id, SUM(m.quantity)::text as quantity, '.implode(', ', $sums), $bindings)
            ->get()->all();
        $dispensed = $this->keyed($rows);
        $sold = [];
        foreach ($rows as $row) {
            foreach (self::SOLD_WINDOWS as $days) {
                $milli = StockUnitQuantity::scaled((string) $row->{'sold_'.$days}, true);
                if ($milli > 0) {
                    $sold[$row->location_id.':'.$row->sku_id][$days] = $milli;
                }
            }
        }
        $treatment = $this->keyed(DB::table('inventory_treatment_usages as u')
            ->leftJoin('inventory_treatment_usage_reversals as r', 'r.usage_id', '=', 'u.id')
            ->where('u.organisation_id', $organisationId)->where('u.kind', 'usage')->whereNull('r.id')
            ->whereIn('u.inventory_location_id', $locationIds)->whereIn('u.inventory_sku_id', $skuIds)
            ->where('u.created_at', '>=', $since)
            ->groupBy('u.inventory_location_id', 'u.inventory_sku_id')
            ->selectRaw('u.inventory_location_id as location_id, u.inventory_sku_id as sku_id, SUM(u.quantity)::text as quantity')
            ->get()->all());
        foreach ($treatment as $key => $quantity) {
            $dispensed[$key] = ($dispensed[$key] ?? 0) + $quantity;
        }

        return [$dispensed, $sold];
    }

    /** The one active preferred supplier term per SKU, from an active supplier (STK-13).
     *
     * @param  list<int>  $skuIds
     * @return array<int,\stdClass>
     */
    private function preferredTerms(int $organisationId, array $skuIds): array
    {
        if ($skuIds === []) {
            return [];
        }
        $terms = [];
        foreach (DB::table('inventory_supplier_sku_terms as t')
            ->join('inventory_suppliers as sup', fn ($join) => $join->on('sup.id', '=', 't.inventory_supplier_id')->on('sup.organisation_id', '=', 't.organisation_id'))
            ->where('t.organisation_id', $organisationId)->where('t.is_active', true)->where('t.is_preferred', true)->where('sup.is_active', true)
            ->whereIn('t.inventory_sku_id', $skuIds)
            ->get(['t.inventory_sku_id', 't.pack_description', 't.pack_quantity', 't.pack_price_sen', 't.lead_time_days', 't.minimum_order_packs', 'sup.name as supplier_name']) as $term) {
            $terms[(int) $term->inventory_sku_id] = $term;
        }

        return $terms;
    }

    /** @param  array<int,\stdClass>  $rows
     * @return array<string,int>
     */
    private function keyed(array $rows): array
    {
        $keyed = [];
        foreach ($rows as $row) {
            $keyed[$row->location_id.':'.$row->sku_id] = StockUnitQuantity::scaled((string) $row->quantity, true);
        }

        return $keyed;
    }
}
