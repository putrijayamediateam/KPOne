<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Shared\Services\ReportCsv;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Owner, 18 Dec 2026 (3:39pm): the Stock list looks like the prototype. One row per medicine (the prototype's product)
 * with its stock in the chosen place, average use a day, days left, first expiry and, for cost holders only, value at
 * cost; the row opens to its batches (the prototype's SKU rows: batch, expiry, stock per place, "Dispense first" on the
 * earliest usable batch, "On hold" on a held one). Read only.
 *
 * Places: the active branch; holders of the all-branches permission also see every active branch and the Central store
 * (locations with no branch), and can pick one or all of them. Everyone else is locked to their branch.
 */
final class StockListService
{
    public const COST_PERMISSION = 'inventory.cost.view.organisation';

    /** shortcut: at most this many medicines are listed; add paging if a catalogue in stock grows past it. */
    public const LIMIT = 600;

    /** shortcut: the Movement pop-up shows the newest lines only; Records has every line with paging. */
    public const MOVEMENT_LIMIT = 300;

    public function __construct(private BranchAccessService $branches, private ReorderSuggestionService $reorder, private WeightedAverageCostService $costs) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(User $actor, array $query): array
    {
        ['zone' => $zone, 'wide' => $wide, 'places' => $places, 'chosen' => $chosen, 'scope' => $scope, 'locations' => $locations] = $this->scope($actor, $query);
        $organisationId = (int) $actor->organisation_id;
        $today = CarbonImmutable::now($zone)->startOfDay();
        $canCost = $actor->can(self::COST_PERMISSION);
        $locationIds = array_map('intval', array_keys($locations));

        $balances = $locationIds === [] ? collect() : DB::table('inventory_stock_balances as b')
            ->join('inventory_batches as batch', fn ($join) => $join->on('batch.id', '=', 'b.inventory_batch_id')->on('batch.organisation_id', '=', 'b.organisation_id'))
            ->where('b.organisation_id', $organisationId)->whereIn('b.inventory_location_id', $locationIds)->where('b.quantity', '>', 0)
            ->groupBy('b.inventory_sku_id', 'b.inventory_batch_id', 'b.inventory_location_id', 'batch.batch_number', 'batch.expiry_date', 'batch.status')
            ->selectRaw('b.inventory_sku_id as sku, b.inventory_batch_id as batch, b.inventory_location_id as location, batch.batch_number, batch.expiry_date::text as expiry, batch.status, SUM(b.quantity)::float as quantity')
            ->get();
        $skuIds = array_values(array_unique(array_map('intval', $balances->pluck('sku')->all())));
        $skus = $skuIds === [] ? collect() : DB::table('inventory_skus as s')->join('inventory_items as i', fn ($join) => $join->on('i.id', '=', 's.inventory_item_id')->on('i.organisation_id', '=', 's.organisation_id'))
            ->where('s.organisation_id', $organisationId)->whereIn('s.id', $skuIds)
            ->orderBy('i.generic_name')->orderBy('s.sku_code')->limit(self::LIMIT)
            ->get(['s.id', 's.sku_code', 's.stock_unit', 'i.generic_name', 'i.strength', 'i.dosage_form']);
        // Owner, 28 Dec 2026: the "No stock" pill lists active items with nothing in the chosen place.
        $empty = DB::table('inventory_skus as s')->join('inventory_items as i', fn ($join) => $join->on('i.id', '=', 's.inventory_item_id')->on('i.organisation_id', '=', 's.organisation_id'))
            ->where('s.organisation_id', $organisationId)->where('s.is_active', true)->where('i.is_active', true)->whereNotIn('s.id', $skuIds)
            ->orderBy('i.generic_name')->orderBy('s.sku_code')->limit(self::LIMIT)
            ->get(['s.id', 's.sku_code', 's.stock_unit', 'i.generic_name', 'i.strength', 'i.dosage_form']);
        $controlled = DB::table('medicine_catalogue_inventory_skus as map')->join('medicine_catalogue_items as m', fn ($join) => $join->on('m.id', '=', 'map.medicine_catalogue_item_id')->on('m.organisation_id', '=', 'map.organisation_id'))
            ->where('map.organisation_id', $organisationId)->where('map.is_active', true)->where('m.is_controlled', true)
            ->pluck('map.inventory_sku_id')->mapWithKeys(fn (mixed $id): array => [(int) $id => true])->all();

        [$usedByLocation] = $this->reorder->used($organisationId, $zone, $locationIds, array_values([...$skuIds, ...array_map('intval', $empty->pluck('id')->all())]));
        $usedPerDay = [];
        foreach ($usedByLocation as $locationSku => $milli) {
            $skuId = (int) explode(':', (string) $locationSku)[1];
            $usedPerDay[$skuId] = ($usedPerDay[$skuId] ?? 0) + $milli / 1000 / ReorderSuggestionService::LOOK_BACK_DAYS;
        }

        $valueSen = [];
        if ($canCost && $skuIds !== []) {
            $keys = array_map(fn (string $key): int => $key === 'central' ? 0 : (int) substr($key, 1), $scope);
            foreach ($this->costs->replay($organisationId, null, $skuIds)['positions'] as $position) {
                if (in_array((int) $position['branch_key'], $keys, true)) {
                    $valueSen[(int) $position['sku_id']] = ($valueSen[(int) $position['sku_id']] ?? 0) + intdiv((int) $position['value_milli_sen'] + 500, 1000);
                }
            }
        }

        // The prototype names each batch's supplier: the supplier of the purchase order it was first received on.
        $batchIds = array_values(array_unique(array_map('intval', $balances->pluck('batch')->all())));
        $suppliers = $batchIds === [] ? [] : DB::table('inventory_goods_receipt_lines as l')
            ->join('inventory_goods_receipts as r', fn ($join) => $join->on('r.id', '=', 'l.goods_receipt_id')->on('r.organisation_id', '=', 'l.organisation_id'))
            ->join('inventory_purchase_orders as o', fn ($join) => $join->on('o.id', '=', 'r.purchase_order_id')->on('o.organisation_id', '=', 'r.organisation_id'))
            ->join('inventory_suppliers as s', fn ($join) => $join->on('s.id', '=', 'o.supplier_id')->on('s.organisation_id', '=', 'o.organisation_id'))
            ->where('l.organisation_id', $organisationId)->whereIn('l.inventory_batch_id', $batchIds)
            ->orderBy('l.id')->get(['l.inventory_batch_id as batch', 's.name'])
            ->reduce(fn (array $carry, object $row): array => $carry + [(int) $row->batch => (string) $row->name], []);

        // Same rule as InventoryBatchEligibility: a recall stops the batch everywhere, a safety hold stops it at its branch.
        $recalled = $batchIds === [] ? [] : DB::table('inventory_batches as b')->join('inventory_skus as s', 's.id', '=', 'b.inventory_sku_id')
            ->join('inventory_recall_batches as rb', fn ($join) => $join->on('rb.inventory_item_id', '=', 's.inventory_item_id')->on('rb.batch_key', '=', DB::raw('upper(btrim(b.batch_number))'))->where('rb.active', true))
            ->where('b.organisation_id', $organisationId)->whereIn('b.id', $batchIds)->pluck('b.id', 'b.id')->all();
        $branchHolds = $batchIds === [] ? [] : DB::table('inventory_batch_hold_states')->where('organisation_id', $organisationId)->whereIn('inventory_batch_id', $batchIds)->whereNotNull('active_action_id')
            ->get(['inventory_batch_id', 'branch_id'])->mapWithKeys(fn (object $row): array => [$row->inventory_batch_id.':b'.$row->branch_id => true])->all();

        $soon = $today->addMonthsNoOverflow(3)->toDateString();
        $byBatch = $balances->groupBy('sku');
        $products = [];
        $under14 = 0;
        $expiringBatches = 0;
        foreach ($skus as $sku) {
            $rows = $byBatch->get($sku->id, collect());
            $batches = [];
            foreach ($rows->groupBy('batch') as $batchRows) {
                $first = $batchRows->first();
                $split = [];
                foreach ($batchRows as $row) {
                    $place = $locations[(int) $row->location];
                    $split[$place] = ($split[$place] ?? 0) + (float) $row->quantity;
                }
                $batches[] = [
                    'batch' => (string) $first->batch_number,
                    'supplier' => $suppliers[(int) $first->batch] ?? null,
                    'expiry' => (string) $first->expiry,
                    'held' => $first->status !== 'available' || isset($recalled[(int) $first->batch])
                        || array_filter(array_keys($split), fn (string $place): bool => isset($branchHolds[$first->batch.':'.$place])) !== [],
                    'quantity' => round((float) $batchRows->sum('quantity'), 3),
                    'split' => array_map(fn (string $key, float $quantity): array => ['place' => $places[$key] ?? $key, 'quantity' => round($quantity, 3)], array_keys($split), array_values($split)),
                ];
            }
            usort($batches, fn (array $a, array $b): int => [$a['expiry'], $a['batch']] <=> [$b['expiry'], $b['batch']]);
            $usable = array_values(array_filter($batches, fn (array $batch): bool => ! $batch['held'] && $batch['expiry'] >= $today->toDateString()));
            foreach ($batches as $i => $batch) {
                $batches[$i]['dispenseFirst'] = $usable !== [] && $batch['batch'] === $usable[0]['batch'] && $batch['expiry'] === $usable[0]['expiry'] && count($batches) > 1;
                if ($batch['expiry'] < $soon) {
                    $expiringBatches++;
                }
            }
            $onHand = round(array_sum(array_column($batches, 'quantity')), 3);
            $perDay = $usedPerDay[(int) $sku->id] ?? 0.0;
            $daysLeft = $perDay > 0 ? (int) floor($onHand / $perDay) : null;
            if ($daysLeft !== null && $daysLeft < 14) {
                $under14++;
            }
            $products[] = [
                'code' => (string) $sku->sku_code,
                'name' => trim($sku->generic_name.' '.($sku->strength ?? '')),
                'form' => (string) ($sku->dosage_form ?? ''),
                'unit' => (string) $sku->stock_unit,
                'controlled' => isset($controlled[(int) $sku->id]),
                'onHand' => $onHand,
                'perDay' => round($perDay, 1),
                'daysLeft' => $daysLeft,
                'firstExpiry' => $usable[0]['expiry'] ?? ($batches[0]['expiry'] ?? null),
                'batches' => $batches,
                ...($canCost ? ['valueSen' => $valueSen[(int) $sku->id] ?? null] : []),
            ];
        }

        return [
            'branch' => $chosen,
            'places' => [...($wide ? [['value' => 'all', 'label' => 'All branches']] : []), ...array_map(fn (string $key, string $label): array => ['value' => $key, 'label' => $label], array_keys($places), array_values($places))],
            'locked' => ! $wide,
            'today' => $today->toDateString(),
            'canCost' => $canCost,
            'tiles' => [
                'products' => count($products),
                'under14' => $under14,
                'expiringBatches' => $expiringBatches,
                ...($canCost ? ['valueSen' => array_sum($valueSen)] : []),
            ],
            'products' => $products,
            'noStock' => $empty->map(function (object $sku) use ($usedPerDay, $controlled, $canCost): array {
                $perDay = $usedPerDay[(int) $sku->id] ?? 0.0;

                return [
                    'code' => (string) $sku->sku_code,
                    'name' => trim($sku->generic_name.' '.($sku->strength ?? '')),
                    'form' => (string) ($sku->dosage_form ?? ''),
                    'unit' => (string) $sku->stock_unit,
                    'controlled' => isset($controlled[(int) $sku->id]),
                    'onHand' => 0,
                    'perDay' => round($perDay, 1),
                    'daysLeft' => $perDay > 0 ? 0 : null,
                    'firstExpiry' => null,
                    'batches' => [],
                    ...($canCost ? ['valueSen' => null] : []),
                ];
            })->values()->all(),
        ];
    }

    /**
     * Places the person may see and the one chosen: the active branch; holders of the all-branches permission also every
     * active branch and the Central store ('central', locations with no branch), or all of them. Patient returns are left out.
     *
     * @param  array<string, mixed>  $query
     * @return array{zone:string,wide:bool,places:array<string,string>,chosen:string,scope:list<string>,locations:array<int,string>}
     */
    private function scope(User $actor, array $query): array
    {
        abort_unless($actor->is_active && $actor->can('inventory.view.branch'), 403);
        $active = $this->branches->activeBranch($actor);
        abort_unless($active instanceof Branch && $active->organisation_id === $actor->organisation_id, 404);
        $organisationId = (int) $actor->organisation_id;
        $wide = $actor->can(InventoryDirectoryService::ALL_BRANCHES_PERMISSION);

        // place key => label: 'central' for the Central store, 'b<id>' for a branch.
        $places = [];
        if ($wide) {
            $places['central'] = 'Central store';
            foreach (DB::table('branches')->where('organisation_id', $organisationId)->where('is_active', true)->orderBy('name')->get(['id', 'name']) as $branch) {
                $places['b'.$branch->id] = (string) $branch->name;
            }
        } else {
            $places['b'.$active->id] = (string) $active->name;
        }
        $chosen = is_string($query['branch'] ?? null) ? $query['branch'] : 'all';
        if (! $wide || ($chosen !== 'all' && ! isset($places[$chosen]))) {
            $chosen = $wide ? 'all' : 'b'.$active->id;
        }
        $scope = $chosen === 'all' ? array_keys($places) : [$chosen];

        $branchIds = array_map(fn (string $key): int => (int) substr($key, 1), array_values(array_filter($scope, fn (string $key): bool => $key !== 'central')));
        /** @var array<int, string> $locations */
        $locations = DB::table('inventory_locations')->where('organisation_id', $organisationId)
            ->where('type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)
            ->where(fn ($place) => $place->whereIn('branch_id', $branchIds)->when(in_array('central', $scope, true), fn ($central) => $central->orWhereNull('branch_id')))
            ->pluck('branch_id', 'id')->map(fn (mixed $branchId): string => $branchId === null ? 'central' : 'b'.$branchId)->all();

        return ['zone' => (string) ($active->timezone ?: config('app.timezone')), 'wide' => $wide, 'places' => $places, 'chosen' => $chosen, 'scope' => $scope, 'locations' => $locations];
    }

    /**
     * Owner, 21 Dec 2026: the prototype's Movement pop-up. One medicine, or one of its batches, in the chosen place:
     * brought forward on the 1st of this month, in and out since then, balance now, and its lines newest first with the
     * balance after each, counted back from today's on-hand. A move between two places in view changes no balance. Read only.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function movement(User $actor, array $query): array
    {
        ['zone' => $zone, 'places' => $places, 'chosen' => $chosen, 'locations' => $locations] = $this->scope($actor, $query);
        $organisationId = (int) $actor->organisation_id;
        $sku = DB::table('inventory_skus as s')->join('inventory_items as i', fn ($join) => $join->on('i.id', '=', 's.inventory_item_id')->on('i.organisation_id', '=', 's.organisation_id'))
            ->where('s.organisation_id', $organisationId)->where('s.sku_code', (string) ($query['code'] ?? ''))
            ->first(['s.id', 's.sku_code', 's.stock_unit', 'i.generic_name', 'i.strength']);
        abort_unless($sku !== null, 404);
        $batch = null;
        if (is_string($query['batch'] ?? null) && $query['batch'] !== '') {
            $batch = DB::table('inventory_batches')->where('organisation_id', $organisationId)->where('inventory_sku_id', $sku->id)
                ->where('batch_number', $query['batch'])->first(['id', 'batch_number', 'expiry_date']);
            abort_unless($batch !== null, 404);
        }
        $locationIds = array_map('intval', array_keys($locations));
        $here = fn (?int $id): bool => $id !== null && isset($locations[$id]);
        $delta = fn (\stdClass $row): float => ($here($row->destination_location_id === null ? null : (int) $row->destination_location_id) ? (float) $row->quantity : 0.0)
            - ($here($row->source_location_id === null ? null : (int) $row->source_location_id) ? (float) $row->quantity : 0.0);

        $now = $locationIds === [] ? 0.0 : (float) DB::table('inventory_stock_balances')->where('organisation_id', $organisationId)->where('inventory_sku_id', $sku->id)
            ->when($batch, fn ($only) => $only->where('inventory_batch_id', $batch->id))->whereIn('inventory_location_id', $locationIds)->sum('quantity');
        $lines = $locationIds === [] ? collect() : DB::table('stock_movements as m')
            ->join('inventory_batches as b', fn ($join) => $join->on('b.id', '=', 'm.inventory_batch_id')->on('b.organisation_id', '=', 'm.organisation_id'))
            ->leftJoin('users as actor', fn ($join) => $join->on('actor.id', '=', 'm.actor_user_id')->on('actor.organisation_id', '=', 'm.organisation_id'))
            ->where('m.organisation_id', $organisationId)->where('m.inventory_sku_id', $sku->id)
            ->when($batch, fn ($only) => $only->where('m.inventory_batch_id', $batch->id))
            ->where(fn ($touch) => $touch->whereIn('m.source_location_id', $locationIds)->orWhereIn('m.destination_location_id', $locationIds))
            ->orderByDesc('m.occurred_at')->orderByDesc('m.id')->limit(self::MOVEMENT_LIMIT)
            ->get(['m.id', 'm.movement_type', 'm.quantity', 'm.reference_type', 'm.reference_public_id', 'm.dispensary_item_batch_allocation_id', 'm.occurred_at',
                'm.source_location_id', 'm.destination_location_id', 'b.batch_number', 'b.expiry_date', 'actor.name as actor_name']);
        /** @var array<int, \stdClass> $found */
        $found = $lines->all();
        $documents = $this->documents($actor, $found);

        $monthStart = CarbonImmutable::now($zone)->startOfMonth();
        $in = 0.0;
        $out = 0.0;
        $balance = $now;
        $rows = [];
        $placeOf = fn (mixed $id): ?string => $id !== null && isset($locations[(int) $id]) ? $places[$locations[(int) $id]] ?? null : null;
        foreach ($lines as $line) {
            $change = $delta($line);
            $at = CarbonImmutable::parse($line->occurred_at)->setTimezone($zone);
            if ($at >= $monthStart) {
                $change > 0 ? $in += $change : $out -= $change;
            }
            $from = $placeOf($line->source_location_id);
            $to = $placeOf($line->destination_location_id);
            $quantity = $this->amount((float) $line->quantity);
            $rows[] = [
                'id' => (int) $line->id,
                'date' => $at->format('j M Y, g:i A'),
                'place' => $from !== null && $to !== null && $from !== $to ? $from.' → '.$to : (string) ($to ?? $from),
                'what' => InventoryDirectoryService::MOVEMENT_LABELS[(string) $line->movement_type] ?? str((string) $line->movement_type)->replace('_', ' ')->title()->toString(),
                // Owner, 21 Dec 2026: the SKU code (product code + expiry YYMM, as on the Stock list) already says the expiry.
                'batch' => $sku->sku_code.'-'.CarbonImmutable::parse((string) $line->expiry_date)->format('ym').' · Batch '.$line->batch_number,
                'reference' => $documents[(int) $line->id]['number'] ?? InventoryDirectoryService::REFERENCE_LABELS[(string) $line->reference_type] ?? 'Inventory movement',
                'referenceHref' => $documents[(int) $line->id]['href'] ?? null,
                'quantity' => $change > 0 ? '+'.$this->amount($change) : ($change < 0 ? '−'.$this->amount(-$change) : '↔ '.$quantity),
                'balance' => $this->amount($balance),
                'by' => $line->actor_name !== null ? (string) $line->actor_name : 'System',
            ];
            $balance -= $change;
        }
        // Lines past the limit are older than every line shown; this month's figures still count them.
        if ($lines->count() === self::MOVEMENT_LIMIT && ($last = $lines->last()) && CarbonImmutable::parse($last->occurred_at)->setTimezone($zone) >= $monthStart) {
            foreach (DB::table('stock_movements as m')->where('m.organisation_id', $organisationId)->where('m.inventory_sku_id', $sku->id)
                ->when($batch, fn ($only) => $only->where('m.inventory_batch_id', $batch->id))
                ->where(fn ($touch) => $touch->whereIn('m.source_location_id', $locationIds)->orWhereIn('m.destination_location_id', $locationIds))
                ->where('m.occurred_at', '>=', $monthStart->utc())->whereNotIn('m.id', $lines->pluck('id'))
                ->get(['m.quantity', 'm.source_location_id', 'm.destination_location_id']) as $older) {
                $change = $delta($older);
                $change > 0 ? $in += $change : $out -= $change;
            }
        }

        $name = trim($sku->generic_name.' '.($sku->strength ?? ''));
        $unit = Str::plural(mb_strtolower((string) $sku->stock_unit));

        return [
            'code' => (string) $sku->sku_code,
            'batch' => $batch?->batch_number,
            'title' => $batch ? $sku->sku_code.'-'.CarbonImmutable::parse((string) $batch->expiry_date)->format('ym') : $name,
            'sub' => ($batch ? $name.' · Batch '.$batch->batch_number : 'All batches of '.$sku->sku_code).' · '.($chosen === 'all' ? 'all branches' : ($places[$chosen] ?? '')),
            'unit' => $unit,
            'branch' => $chosen,
            'monthStart' => $monthStart->format('j M'),
            'tiles' => ['broughtForward' => $this->amount($now - $in + $out), 'in' => $this->amount($in), 'out' => $this->amount($out), 'now' => $this->amount($now)],
            'rows' => $rows,
            'more' => $lines->count() === self::MOVEMENT_LIMIT,
        ];
    }

    /**
     * The pop-up's Download CSV: the same lines, for holders of the Activity download permission, with one audit row that
     * keeps the medicine, place and row count, never the rows.
     *
     * @param  array<string, mixed>  $query
     * @return array{filename:string,csv:string}
     */
    public function movementCsv(User $actor, array $query): array
    {
        abort_unless($actor->can(InventoryDirectoryService::ACTIVITY_EXPORT_PERMISSION), 403);
        $ledger = $this->movement($actor, $query);
        /** @var list<array<string, mixed>> $rows */
        $rows = $ledger['rows'];

        return DB::transaction(function () use ($actor, $ledger, $rows): array {
            $branch = $this->branches->activeBranch($actor);
            $csv = ReportCsv::encode(
                ['Date and time', 'Place', 'Transaction', 'Batch', 'Reference', 'Quantity', 'Balance', 'By'],
                array_map(fn (array $row): array => [(string) $row['date'], (string) $row['place'], (string) $row['what'], (string) $row['batch'], (string) $row['reference'], ltrim(str_replace('−', '-', (string) $row['quantity']), '+'), (string) $row['balance'], (string) $row['by']], $rows),
                [['Movement'], ['Medicine', $ledger['title']], ['Where', $ledger['sub']], ['Unit', $ledger['unit']]],
            );
            app(AuditRecorder::class)->record('inventory.movement.exported', null, [
                'sku_code' => $ledger['code'], 'batch' => $ledger['batch'] !== null, 'place' => $ledger['branch'], 'row_count' => count($rows),
            ], $actor, $branch);

            return ['filename' => Str::slug($ledger['code'].' '.($ledger['batch'] ?? '').' '.$ledger['branch']).'-movement.csv', 'csv' => $csv];
        });
    }

    /**
     * Owner, 21 Dec 2026 ("nak no invoice dan linknya"): the document number behind each line, as the prototype shows it:
     * the patient's invoice for a dispense (linked to the visit's invoice page for people who may open it), the purchase
     * order for a goods receipt, the request number for a store request and the stock take number for a count.
     *
     * @param  array<int, \stdClass>  $lines
     * @return array<int, array{number:string,href:?string}>
     */
    public function documents(User $actor, array $lines): array
    {
        $organisationId = (int) $actor->organisation_id;
        $byType = fn (string $type): array => array_values(array_unique(array_map(fn (\stdClass $line): string => (string) $line->reference_public_id,
            array_filter($lines, fn (\stdClass $line): bool => $line->reference_type === $type))));
        $numbers = [];
        foreach ([
            'inventory_goods_receipt' => DB::table('inventory_goods_receipts as r')->join('inventory_purchase_orders as po', fn ($join) => $join->on('po.id', '=', 'r.purchase_order_id')->on('po.organisation_id', '=', 'r.organisation_id'))
                ->where('r.organisation_id', $organisationId)->whereIn('r.public_id', $byType('inventory_goods_receipt'))->pluck('po.order_number', 'r.public_id'),
            'inventory_stock_request' => DB::table('inventory_stock_requests')->where('organisation_id', $organisationId)->whereIn('public_id', $byType('inventory_stock_request'))->pluck('request_number', 'public_id'),
            'inventory_stocktake' => DB::table('inventory_stocktakes')->where('organisation_id', $organisationId)->whereIn('public_id', $byType('inventory_stocktake'))->pluck('stocktake_number', 'public_id'),
        ] as $type => $found) {
            foreach ($found as $publicId => $number) {
                $numbers[$type.':'.$publicId] = (string) $number;
            }
        }

        $allocations = array_values(array_filter(array_map(fn (\stdClass $line): ?int => $line->dispensary_item_batch_allocation_id === null ? null : (int) $line->dispensary_item_batch_allocation_id, $lines)));
        $invoices = $allocations === [] ? collect() : DB::table('dispensary_item_batch_allocations as a')
            ->join('dispensary_items as i', fn ($join) => $join->on('i.id', '=', 'a.dispensary_item_id')->on('i.organisation_id', '=', 'a.organisation_id'))
            ->join('dispensary_handoffs as h', fn ($join) => $join->on('h.id', '=', 'i.dispensary_handoff_id')->on('h.organisation_id', '=', 'i.organisation_id'))
            ->join('dispensary_cases as c', fn ($join) => $join->on('c.id', '=', 'h.dispensary_case_id')->on('c.organisation_id', '=', 'h.organisation_id'))
            ->join('visits as v', fn ($join) => $join->on('v.id', '=', 'c.visit_id')->on('v.organisation_id', '=', 'c.organisation_id'))
            ->where('a.organisation_id', $organisationId)->whereIn('a.id', $allocations)
            ->selectRaw('a.id, v.visit_number, (select inv.invoice_number from invoices inv where inv.visit_id = c.visit_id and inv.organisation_id = c.organisation_id and inv.invoice_number is not null order by inv.id desc limit 1) as invoice_number')
            ->get()->keyBy('id');
        $canOpen = $actor->can('visits.history.view.branch');

        $documents = [];
        foreach ($lines as $line) {
            if ($line->dispensary_item_batch_allocation_id !== null) {
                $invoice = $invoices->get((int) $line->dispensary_item_batch_allocation_id);
                if ($invoice !== null && $invoice->invoice_number !== null) {
                    $documents[(int) $line->id] = ['number' => (string) $invoice->invoice_number, 'href' => $canOpen ? '/visits/'.rawurlencode((string) $invoice->visit_number).'/invoice' : null];
                }

                continue;
            }
            $number = $numbers[$line->reference_type.':'.$line->reference_public_id] ?? null;
            if ($number !== null) {
                // Run test (owner, 21 Dec 2026): a goods receipt's PO number opens that order, as the prototype links it.
                $documents[(int) $line->id] = ['number' => $number, 'href' => $line->reference_type === 'inventory_goods_receipt' ? '/inventory/purchase-orders?po='.rawurlencode($number) : null];
            }
        }

        return $documents;
    }

    private function amount(float $value): string
    {
        return rtrim(rtrim(number_format(round($value, 3), 3, '.', ','), '0'), '.');
    }
}
