<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Shared\Services\ReportCsv;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InventoryDirectoryService
{
    private const PER_PAGE = 25;

    public const MOVEMENT_TYPES = [
        StockMovement::TYPE_EXPIRY_WRITEOFF,
        StockMovement::TYPE_STOCK_WRITEOFF,
        StockMovement::TYPE_OPENING,
        StockMovement::TYPE_TRANSFER,
        StockMovement::TYPE_DISPENSE,
        StockMovement::TYPE_PURCHASE_RECEIPT,
        StockMovement::TYPE_TRANSFER_DISPATCH,
        StockMovement::TYPE_TRANSFER_RECEIPT,
        StockMovement::TYPE_STOCKTAKE_GAIN,
        StockMovement::TYPE_STOCKTAKE_LOSS,
        StockMovement::TYPE_ADJUSTMENT_IN,
        StockMovement::TYPE_ADJUSTMENT_OUT,
        StockMovement::TYPE_SUPPLIER_RETURN,
        StockMovement::TYPE_TREATMENT_USAGE,
        StockMovement::TYPE_TREATMENT_WASTE,
        StockMovement::TYPE_DISPENSARY_RETURN,
    ];

    public const MOVEMENT_LABELS = [
        StockMovement::TYPE_EXPIRY_WRITEOFF => 'Expiry Write-off',
        StockMovement::TYPE_STOCK_WRITEOFF => 'Stock Write-off',
        StockMovement::TYPE_OPENING => 'Opening Balance',
        StockMovement::TYPE_TRANSFER => 'Inventory Transfer',
        StockMovement::TYPE_DISPENSE => 'Dispense',
        StockMovement::TYPE_PURCHASE_RECEIPT => 'Purchase Receipt',
        StockMovement::TYPE_TRANSFER_DISPATCH => 'Transfer Dispatch',
        StockMovement::TYPE_TRANSFER_RECEIPT => 'Transfer Receipt',
        StockMovement::TYPE_STOCKTAKE_GAIN => 'Stock Count Gain',
        StockMovement::TYPE_STOCKTAKE_LOSS => 'Stock Count Loss',
        StockMovement::TYPE_ADJUSTMENT_IN => 'Adjustment In',
        StockMovement::TYPE_ADJUSTMENT_OUT => 'Adjustment Out',
        StockMovement::TYPE_SUPPLIER_RETURN => 'Supplier Return',
        StockMovement::TYPE_TREATMENT_USAGE => 'Treatment Room Use',
        StockMovement::TYPE_TREATMENT_WASTE => 'Treatment Room Waste',
        StockMovement::TYPE_DISPENSARY_RETURN => 'Patient Return',
    ];

    /** What each movement came from, in plain words (Records and the Movement pop-up). */
    public const REFERENCE_LABELS = [
        'dispensary_allocation' => 'Dispensary',
        'inventory_transfer' => 'Inventory transfer',
        'inventory_opening_balance' => 'Opening balance',
        'inventory_goods_receipt' => 'Goods receipt',
        'inventory_stock_request' => 'Stock request transfer',
        'inventory_stocktake' => 'Stocktake',
        'inventory_adjustment' => 'Manual adjustment',
        'inventory_supplier_return' => 'Supplier return',
        'inventory_treatment_usage' => 'Treatment room usage',
        'inventory_unordered_item' => 'Item not on the order',
        'dispensary_return_check' => 'Patient return check',
    ];

    public const ALL_BRANCHES_PERMISSION = 'inventory.stock.all_branches.view.organisation';

    public const ACTIVITY_EXPORT_PERMISSION = 'inventory.activity.export.branch';

    public const STOCK_EXPORT_PERMISSION = 'inventory.stock.export.branch';

    public function __construct(private BranchAccessService $branches) {}

    /**
     * @param  array{tab:string,search:?string,location:?string,status:?string,movement_type:?string,date_from:?string,date_to:?string,batch:?string,page:int}  $filters
     * @return array<string, mixed>
     */
    public function directory(User $actor, array $filters): array
    {
        abort_unless($actor->is_active && $actor->can('inventory.view.branch'), 403);
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);

        $locationId = $this->locationId($actor, $branch, $filters['location']);
        $results = match ($filters['tab']) {
            'batches' => $this->batches($actor, $branch, $filters, $locationId),
            'movements' => $this->movements($actor, $branch, $filters, $locationId),
            default => $this->stock($actor, $branch, $filters, $locationId),
        };

        return [
            'tab' => $filters['tab'],
            'branch' => $branch->name,
            'branchTimezone' => $branch->timezone,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'location' => $filters['location'] ?? '',
                'status' => $filters['status'] ?? '',
                'movementType' => $filters['movement_type'] ?? '',
                'dateFrom' => $filters['date_from'] ?? '',
                'dateTo' => $filters['date_to'] ?? '',
                'batch' => $filters['batch'] ?? '',
            ],
            'locations' => $this->locations($actor, $branch, $filters['location']),
            'summary' => $this->summary($actor, $branch),
            ...$results,
        ];
    }

    /**
     * CSV downloads, first batch (owner, 15 Dec 2026): Activity (every movement, with who made it) or Live stock (one row
     * per batch and place, with expiry), with the page's own filters, at the active branch only. Up to 5,000 rows; the
     * audit row keeps the filters and the row count, never the rows.
     *
     * @param  'activity'|'stock'  $kind
     * @param  array{tab:string,search:?string,location:?string,status:?string,movement_type:?string,date_from:?string,date_to:?string,batch:?string,page:int}  $filters
     * @return array{filename:string,csv:string}
     */
    public function csv(User $actor, string $kind, array $filters): array
    {
        $permission = $kind === 'activity' ? self::ACTIVITY_EXPORT_PERMISSION : self::STOCK_EXPORT_PERMISSION;
        abort_unless($actor->is_active && $actor->can('inventory.view.branch') && $actor->can($permission), 403);
        $branch = $this->branches->activeBranch($actor);
        // The same branch rule as the page: the active branch, which activeBranch() only returns when the person may use it.
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);

        return DB::transaction(function () use ($actor, $kind, $filters, $branch): array {
            $filters['page'] = 1;
            $locationId = $this->locationId($actor, $branch, $filters['location']);
            // One row past the limit, so ReportCsv refuses a list that is too long instead of cutting it short.
            $rows = $kind === 'activity'
                ? $this->movements($actor, $branch, $filters, $locationId, ReportCsv::MAX_ROWS + 1)['data']
                : $this->batches($actor, $branch, $filters, $locationId, ReportCsv::MAX_ROWS + 1)['data'];
            $name = fn (array $row): string => (string) ($row['medicineName'] ?? $row['itemName']);
            // A plain signed number for spreadsheets (a leading + would be quoted by the formula guard); a move between two
            // places in the branch keeps its size, and From or to says where.
            $signed = fn (array $row): string => str_contains((string) $row['quantityDisplay'], ' / ') ? (string) $row['quantity'] : ltrim((string) $row['quantityDisplay'], '+');
            $csv = $kind === 'activity'
                ? ReportCsv::encode(
                    ['Date and time', 'Type', 'Medicine', 'SKU', 'Batch', 'Quantity', 'Unit', 'From or to', 'Reference', 'By'],
                    array_map(fn (array $row): array => [(string) $row['occurredAt'], (string) $row['typeLabel'], $name($row), (string) $row['skuCode'],
                        (string) $row['batchNumber'], $signed($row), (string) $row['stockUnit'], (string) $row['direction'], (string) $row['reference'], (string) $row['by']], $rows),
                    [['Activity'], ['Branch', $branch->name], ['Times', $branch->timezone]],
                )
                : ReportCsv::encode(
                    ['Medicine', 'SKU', 'Batch', 'Place', 'Quantity', 'Unit', 'Expiry date', 'Expiry', 'Received', 'Status'],
                    array_map(fn (array $row): array => [$name($row), (string) $row['skuCode'], (string) $row['batchNumber'], (string) $row['location'],
                        (string) $row['quantity'], (string) $row['stockUnit'], (string) $row['expiryDate'], (string) $row['expiryStatus'],
                        (string) ($row['receivedDate'] ?? ''), (string) $row['batchStatus']], $rows),
                    [['Live stock'], ['Branch', $branch->name], ['As at', CarbonImmutable::now($branch->timezone)->format('j M Y, g:i A')]],
                );
            app(AuditRecorder::class)->record('inventory.'.$kind.'.exported', null, [
                'row_count' => count($rows),
                'search' => $filters['search'] !== null && $filters['search'] !== '', 'location' => $filters['location'] !== null,
                'status' => $filters['status'], 'movement_type' => $filters['movement_type'],
                'from' => $filters['date_from'], 'to' => $filters['date_to'], 'batch' => $filters['batch'] !== null && $filters['batch'] !== '',
            ], $actor, $branch);

            return ['filename' => ($kind === 'activity' ? 'activity' : 'live-stock').'-'.Str::slug($branch->name).'-'.CarbonImmutable::now($branch->timezone)->format('Y-m-d').'.csv', 'csv' => $csv];
        });
    }

    private function locationId(User $actor, Branch $branch, ?string $publicId): ?int
    {
        if (! $publicId) {
            return null;
        }
        $id = DB::table('inventory_locations')->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)->where('public_id', $publicId)->value('id');
        abort_unless($id, 404);

        return (int) $id;
    }

    /** @return list<array{publicId:string,name:string,type:string}> */
    private function locations(User $actor, Branch $branch, ?string $selected): array
    {
        $choices = app(InventoryPickerService::class)->choices($actor, $branch, 'locations', 'directory');
        if ($selected && ! in_array($selected, array_column($choices, 'publicId'), true)) {
            $location = DB::table('inventory_locations')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->where('public_id', $selected)->first(['public_id as publicId', 'name', 'type']);
            if ($location) {
                $choices = [get_object_vars($location), ...array_slice($choices, 0, 24)];
            }
        }

        return array_map(fn (array $row): array => ['publicId' => (string) $row['publicId'], 'name' => (string) $row['name'], 'type' => $this->label((string) $row['type'])], $choices);

    }

    /** @param array{tab:string,search:?string,location:?string,status:?string,movement_type:?string,date_from:?string,date_to:?string,batch:?string,page:int} $filters
     * @return array{data:list<array<string, mixed>>,total:int,currentPage:int,lastPage:int,groups:list<array<string, mixed>>,places:list<array{key:string,label:string,own:bool}>}
     */
    private function stock(User $actor, Branch $branch, array $filters, ?int $locationId): array
    {
        $query = $this->balanceQuery($actor, $branch);
        $localDate = now()->setTimezone($branch->timezone)->toDateString();
        $this->applyCommonFilters($query, $filters, $locationId, $localDate);
        $this->applyBatchFilter($query, $filters['batch']);
        // STK-66b (owner pick C, 15 Dec 2026): one row per medicine with its batches inside, so a page is a page of
        // medicines; `data` keeps one row per batch and location, and `groups` adds each medicine's totals.
        $results = (clone $query)->reorder()->select('s.id', 's.sku_code')->groupBy('s.id', 's.sku_code')->orderBy('s.sku_code')->paginate(self::PER_PAGE, page: $filters['page']);
        $pageSkuIds = array_values(array_map(fn (mixed $row): int => (int) ((array) $row)['id'], $results->items()));
        $rows = $pageSkuIds === [] ? [] : $query->whereIn('s.id', $pageSkuIds)->orderBy('s.sku_code')->orderBy('batch.expiry_date')->orderBy('l.name')->get()->all();
        $medicineNames = $this->medicineNames($actor, $pageSkuIds);
        // STK-45: Report a difference, for P10 holders only. Returns locations are counted with Stock count directly.
        $differences = app(DifferenceReportService::class)->forRows($actor, $branch, array_values(array_map(fn (mixed $row): int => (int) ((array) $row)['id'], $rows)));
        $data = [];
        $groups = [];
        foreach ($rows as $row) {
            $values = (array) $row;
            $expiryDate = CarbonImmutable::parse($values['expiry_date'])->toDateString();
            $returned = $values['location_type'] === InventoryLocation::TYPE_DISPENSARY_RETURNS;
            $available = ! $returned && (float) $values['quantity'] > 0 && (bool) $values['location_active'] && $values['eligibility_reason'] === null;
            $data[] = [
                'skuCode' => (string) $values['sku_code'], 'itemName' => $this->itemName($values),
                'medicineName' => $medicineNames[(int) $values['inventory_sku_id']] ?? null,
                'location' => (string) $values['location_name'], 'locationType' => $this->label((string) $values['location_type']),
                'branch' => $branch->name, 'quantity' => $this->quantity((string) $values['quantity']),
                'stockUnit' => (string) $values['stock_unit'], 'batchNumber' => (string) $values['batch_number'],
                'expiryDate' => CarbonImmutable::parse($expiryDate)->format('j M Y'),
                'expired' => $expiryDate <= $localDate,
                'receivedDate' => $values['received_at'] ? CarbonImmutable::parse($values['received_at'])->format('j M Y') : null,
                'active' => (bool) $values['item_active'] && (bool) $values['sku_active'],
                'available' => $available,
                'availabilityStatus' => $returned ? 'Patient return' : ($values['hold_reason'] ? 'Held' : ($available ? 'Available' : 'Unavailable')),
                ...($values['hold_reason'] ? ['holdReason' => $values['hold_reason']] : []),
                ...(isset($differences[(int) $values['id']]) ? ['difference' => $differences[(int) $values['id']]] : []),
            ];
            $sku = (string) $values['sku_code'];
            $group = $groups[$sku] ?? ['skuCode' => $sku, 'skuPublicId' => (string) $values['sku_public_id'], 'itemName' => $this->itemName($values),
                'medicineName' => $medicineNames[(int) $values['inventory_sku_id']] ?? null, 'stockUnit' => (string) $values['stock_unit'],
                '_milli' => 0, 'batchCount' => 0, 'earliestExpiry' => null, 'expired' => false, '_expiry' => null];
            // Returned stock is never usable, so it stays out of the medicine's total (its own row still shows it).
            if (! $returned) {
                $group['_milli'] += (int) round((float) $values['quantity'] * 1000); // quantities hold 3 decimals
            }
            $group['batchCount']++;
            if ((float) $values['quantity'] > 0 && ($group['_expiry'] === null || $expiryDate < $group['_expiry'])) {
                $group['_expiry'] = $expiryDate;
                $group['earliestExpiry'] = CarbonImmutable::parse($expiryDate)->format('j M Y');
                $group['expired'] = $expiryDate <= $localDate;
            }
            $groups[$sku] = $group;
        }
        $groups = array_values(array_map(function (array $group): array {
            $group['quantity'] = $this->quantity(number_format($group['_milli'] / 1000, 3, '.', ''));
            unset($group['_expiry'], $group['_milli']);

            return $group;
        }, $groups));

        $places = $this->places($actor, $branch);
        $onHand = $this->onHandByPlace($actor, $branch, $pageSkuIds, array_column($places, 'key'));
        foreach ($groups as $index => $group) {
            $groups[$index]['byPlace'] = $onHand[$group['skuCode']] ?? [];
        }

        return [...$this->page($results, $data), 'groups' => $groups, 'places' => $places];
    }

    /**
     * Inventory rebuild, Menu 1 (owner, 15 Dec 2026): stock by location. The active branch comes first; holders of
     * the all-branches permission also see every other active branch and the central store (locations with no branch).
     *
     * @return list<array{key:string,label:string,own:bool}>
     */
    private function places(User $actor, Branch $branch): array
    {
        $places = [['key' => 'b'.$branch->id, 'label' => $branch->name, 'own' => true]];
        if (! $actor->can(self::ALL_BRANCHES_PERMISSION)) {
            return $places;
        }
        $others = DB::table('branches')->where('organisation_id', $actor->organisation_id)->where('is_active', true)
            ->where('id', '<>', $branch->id)->orderBy('name')->get(['id', 'name']);
        foreach ($others as $other) {
            $places[] = ['key' => 'b'.$other->id, 'label' => (string) $other->name, 'own' => false];
        }
        $places[] = ['key' => 'central', 'label' => 'Central store', 'own' => false];

        return $places;
    }

    /**
     * On-hand quantity per SKU code and place, with a risk state from the place's reorder and maximum levels (owner,
     * 15 Dec 2026, option B in colour): out, low (at or below reorder), soon (up to 1.5 times reorder), over (above the
     * maximum), ok, or none when no reorder level is set. Returned stock (never usable) is left out. `daysLeft` (Menu 1,
     * 15 Dec 2026) is on hand over the place's average daily use, the same 90-day rate as Reorder suggestions; null with
     * no use in that window.
     *
     * @param  list<int>  $skuIds
     * @param  list<string>  $keys
     * @return array<string, array<string, array{quantity:string,state:string,daysLeft:?int}>>
     */
    private function onHandByPlace(User $actor, Branch $branch, array $skuIds, array $keys): array
    {
        if ($skuIds === []) {
            return [];
        }
        $branchIds = array_map(fn (string $key): int => (int) substr($key, 1), array_filter($keys, fn (string $key): bool => $key !== 'central'));
        $places = fn (Builder $query) => $query->where('l.organisation_id', $actor->organisation_id)
            ->where('l.type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)
            ->where(fn (Builder $place) => $place->whereIn('l.branch_id', $branchIds)
                ->when(in_array('central', $keys, true), fn (Builder $central) => $central->orWhereNull('l.branch_id')));
        $stock = DB::table('inventory_stock_balances as balance')
            ->join('inventory_locations as l', fn ($join) => $join->on('l.id', '=', 'balance.inventory_location_id')->on('l.organisation_id', '=', 'balance.organisation_id'))
            ->where('balance.organisation_id', $actor->organisation_id)->whereIn('balance.inventory_sku_id', $skuIds)
            ->tap($places)->groupBy('balance.inventory_sku_id', 'l.branch_id')
            ->get(['balance.inventory_sku_id as sku_id', 'l.branch_id', DB::raw('SUM(balance.quantity) as quantity')]);
        $levels = DB::table('inventory_reorder_levels as level')
            ->join('inventory_locations as l', fn ($join) => $join->on('l.id', '=', 'level.inventory_location_id')->on('l.organisation_id', '=', 'level.organisation_id'))
            ->where('level.organisation_id', $actor->organisation_id)->whereIn('level.inventory_sku_id', $skuIds)
            ->tap($places)->groupBy('level.inventory_sku_id', 'l.branch_id')
            ->get(['level.inventory_sku_id as sku_id', 'l.branch_id', DB::raw('SUM(level.reorder_level) as reorder'), DB::raw('SUM(level.max_level) as maximum'), DB::raw('COUNT(level.max_level) as with_max'), DB::raw('COUNT(*) as levels')]);
        $key = fn (\stdClass $row): string => $row->sku_id.'|'.($row->branch_id === null ? 'central' : 'b'.$row->branch_id);
        $quantities = [];
        foreach ($stock as $row) {
            $quantities[$key($row)] = (float) $row->quantity;
        }
        $limits = [];
        foreach ($levels as $row) {
            $limits[$key($row)] = ['reorder' => (float) $row->reorder, 'max' => (int) $row->with_max === (int) $row->levels ? (float) $row->maximum : null];
        }
        $codes = DB::table('inventory_skus')->where('organisation_id', $actor->organisation_id)->whereIn('id', $skuIds)->pluck('sku_code', 'id');
        $placeOf = DB::table('inventory_locations as l')->tap($places)->pluck('l.branch_id', 'l.id')
            ->map(fn (mixed $branchId): string => $branchId === null ? 'central' : 'b'.$branchId)->all();
        [$usedByLocation] = app(ReorderSuggestionService::class)->used((int) $actor->organisation_id, $branch->timezone, array_map('intval', array_keys($placeOf)), $skuIds);
        $used = [];
        foreach ($usedByLocation as $locationSku => $milli) {
            [$locationId, $skuId] = explode(':', $locationSku);
            $used[$skuId.'|'.$placeOf[(int) $locationId]] = ($used[$skuId.'|'.$placeOf[(int) $locationId]] ?? 0) + $milli;
        }
        $onHand = [];
        foreach ($skuIds as $skuId) {
            foreach ($keys as $place) {
                $quantity = $quantities[$skuId.'|'.$place] ?? 0.0;
                $limit = $limits[$skuId.'|'.$place] ?? null;
                $onHand[(string) $codes[$skuId]][$place] = [
                    'quantity' => $this->quantity(number_format($quantity, 3, '.', '')),
                    'state' => $this->placeState($quantity, $limit),
                    'daysLeft' => isset($used[$skuId.'|'.$place]) && $used[$skuId.'|'.$place] > 0
                        ? (int) floor($quantity * 1000 / ($used[$skuId.'|'.$place] / ReorderSuggestionService::LOOK_BACK_DAYS)) : null,
                ];
            }
        }

        return $onHand;
    }

    /** @param array{reorder:float,max:?float}|null $limit */
    private function placeState(float $quantity, ?array $limit): string
    {
        return match (true) {
            $quantity <= 0 => 'out',
            $limit === null || $limit['reorder'] <= 0 => $limit !== null && $limit['max'] !== null && $quantity > $limit['max'] ? 'over' : 'none',
            $quantity <= $limit['reorder'] => 'low',
            $limit['max'] !== null && $quantity > $limit['max'] => 'over',
            $quantity <= $limit['reorder'] * 1.5 => 'soon',
            default => 'ok',
        };
    }

    private function applyBatchFilter(Builder $query, ?string $batch): void
    {
        if ($batch) {
            $query->whereRaw('LOWER(batch.batch_number) LIKE ?', ['%'.mb_strtolower($batch).'%']);
        }
    }

    /** @param array{tab:string,search:?string,location:?string,status:?string,movement_type:?string,date_from:?string,date_to:?string,batch:?string,page:int} $filters
     * @return array{data:list<array<string, mixed>>,total:int,currentPage:int,lastPage:int}
     */
    private function batches(User $actor, Branch $branch, array $filters, ?int $locationId, int $perPage = self::PER_PAGE): array
    {
        $query = $this->balanceQuery($actor, $branch);
        $localDate = now()->setTimezone($branch->timezone)->toDateString();
        $this->applyCommonFilters($query, $filters, $locationId, $localDate);
        $this->applyBatchFilter($query, $filters['batch']);
        $results = $query->orderBy('batch.expiry_date')->orderBy('s.sku_code')->paginate($perPage, page: $filters['page']);
        $medicineNames = $this->medicineNames($actor, $this->skuIds($results->items()));
        $data = [];
        foreach ($results->items() as $row) {
            $values = (array) $row;
            $data[] = [
                'skuCode' => (string) $values['sku_code'], 'itemName' => $this->itemName($values),
                'medicineName' => $medicineNames[(int) $values['inventory_sku_id']] ?? null,
                'batchNumber' => (string) $values['batch_number'], 'location' => (string) $values['location_name'],
                'quantity' => $this->quantity((string) $values['quantity']), 'stockUnit' => (string) $values['stock_unit'],
                'expiryDate' => CarbonImmutable::parse($values['expiry_date'])->format('j M Y'),
                'expiryStatus' => (string) $values['expiry_date'] <= $localDate ? 'Expired' : 'Valid',
                'receivedDate' => $values['received_at'] ? CarbonImmutable::parse($values['received_at'])->format('j M Y') : null,
                'batchStatus' => $values['hold_reason'] ? 'Held' : $this->label((string) $values['batch_status']),
                ...($values['hold_reason'] ? ['holdReason' => $values['hold_reason']] : []),
            ];
        }

        return $this->page($results, $data);
    }

    /** @param array{tab:string,search:?string,location:?string,status:?string,movement_type:?string,date_from:?string,date_to:?string,batch:?string,page:int} $filters
     * @return array{data:list<array<string, mixed>>,total:int,currentPage:int,lastPage:int}
     */
    private function movements(User $actor, Branch $branch, array $filters, ?int $locationId, int $perPage = self::PER_PAGE): array
    {
        $query = InventoryMovementProjection::query($actor->organisation_id, $branch->id)
            ->select(['movement.id', 'movement.movement_type', 'movement.quantity', 'movement.reference_type', 'movement.reference_public_id', 'movement.dispensary_item_batch_allocation_id', 'movement.occurred_at',
                's.id as inventory_sku_id', 's.sku_code', 's.stock_unit', 'i.generic_name', 'i.brand_name', 'i.strength', 'i.dosage_form',
                'batch.batch_number', 'source.name as source_name', 'destination.name as destination_name', 'actor.name as actor_name']);
        // Menu 7 (owner, 15 Dec 2026): who made each movement, as the prototype's Activity shows it.
        $query->leftJoin('users as actor', fn ($join) => $join->on('actor.id', '=', 'movement.actor_user_id')->on('actor.organisation_id', '=', 'movement.organisation_id'));
        $this->applySearch($query, $filters['search']);
        if ($filters['movement_type']) {
            $query->where('movement.movement_type', $filters['movement_type']);
        }
        if ($filters['date_from']) {
            $query->where('movement.occurred_at', '>=', CarbonImmutable::parse($filters['date_from'], $branch->timezone)->startOfDay()->utc());
        }
        if ($filters['date_to']) {
            $query->where('movement.occurred_at', '<=', CarbonImmutable::parse($filters['date_to'], $branch->timezone)->endOfDay()->utc());
        }
        if ($filters['batch']) {
            $query->whereRaw('LOWER(batch.batch_number) LIKE ?', ['%'.mb_strtolower($filters['batch']).'%']);
        }
        if ($locationId) {
            $query->where(fn (Builder $location) => $location->where('movement.source_location_id', $locationId)->orWhere('movement.destination_location_id', $locationId));
        }
        $results = $query->orderByDesc('movement.occurred_at')->orderByDesc('movement.id')->paginate($perPage, page: $filters['page']);
        $medicineNames = $this->medicineNames($actor, $this->skuIds($results->items()));
        $balances = $this->balancesAfter($actor, $branch, $results->items());
        /** @var array<int, \stdClass> $lines */
        $lines = $results->items();
        $documents = app(StockListService::class)->documents($actor, $lines);
        $data = [];
        foreach ($results->items() as $row) {
            $values = (array) $row;
            $type = (string) $values['movement_type'];
            $quantity = $this->quantity((string) $values['quantity']);
            $data[] = [
                'occurredAt' => CarbonImmutable::parse($values['occurred_at'])->setTimezone($branch->timezone)->format('j M Y, g:i A'),
                'by' => $values['actor_name'] !== null ? (string) $values['actor_name'] : 'System',
                'type' => $type, 'typeLabel' => self::MOVEMENT_LABELS[$type] ?? $this->label($type),
                'skuCode' => (string) $values['sku_code'], 'itemName' => $this->itemName($values),
                'medicineName' => $medicineNames[(int) $values['inventory_sku_id']] ?? null,
                'quantity' => $quantity, 'quantityDisplay' => match ($type) {
                    StockMovement::TYPE_OPENING,
                    StockMovement::TYPE_PURCHASE_RECEIPT,
                    StockMovement::TYPE_TRANSFER_RECEIPT,
                    StockMovement::TYPE_STOCKTAKE_GAIN,
                    StockMovement::TYPE_ADJUSTMENT_IN,
                    StockMovement::TYPE_DISPENSARY_RETURN => '+'.$quantity,
                    StockMovement::TYPE_DISPENSE,
                    StockMovement::TYPE_TRANSFER_DISPATCH,
                    StockMovement::TYPE_STOCKTAKE_LOSS,
                    StockMovement::TYPE_ADJUSTMENT_OUT,
                    StockMovement::TYPE_SUPPLIER_RETURN,
                    StockMovement::TYPE_TREATMENT_USAGE,
                    StockMovement::TYPE_TREATMENT_WASTE => '-'.$quantity,
                    StockMovement::TYPE_TRANSFER => '-'.$quantity.' / +'.$quantity,
                    default => $quantity,
                },
                'stockUnit' => (string) $values['stock_unit'], 'source' => $values['source_name'], 'destination' => $values['destination_name'],
                'direction' => match ($type) {
                    StockMovement::TYPE_OPENING,
                    StockMovement::TYPE_PURCHASE_RECEIPT,
                    StockMovement::TYPE_TRANSFER_RECEIPT,
                    StockMovement::TYPE_STOCKTAKE_GAIN,
                    StockMovement::TYPE_ADJUSTMENT_IN,
                    StockMovement::TYPE_DISPENSARY_RETURN => 'To '.($values['destination_name'] ?? 'inventory'),
                    StockMovement::TYPE_DISPENSE,
                    StockMovement::TYPE_TRANSFER_DISPATCH,
                    StockMovement::TYPE_STOCKTAKE_LOSS,
                    StockMovement::TYPE_ADJUSTMENT_OUT,
                    StockMovement::TYPE_SUPPLIER_RETURN,
                    StockMovement::TYPE_TREATMENT_USAGE,
                    StockMovement::TYPE_TREATMENT_WASTE => 'From '.($values['source_name'] ?? 'inventory'),
                    StockMovement::TYPE_TRANSFER => ($values['source_name'] ?? 'Inventory').' → '.($values['destination_name'] ?? 'Inventory'),
                    default => $values['source_name'] && $values['destination_name']
                        ? $values['source_name'].' → '.$values['destination_name']
                        : ($values['source_name'] ? 'From '.$values['source_name'] : ($values['destination_name'] ? 'To '.$values['destination_name'] : 'Inventory')),
                },
                'batchNumber' => (string) $values['batch_number'],
                'balance' => isset($balances[(int) $values['id']]) ? $this->quantity($balances[(int) $values['id']]) : null,
                'reference' => $documents[(int) $values['id']]['number'] ?? self::REFERENCE_LABELS[(string) $values['reference_type']] ?? 'Inventory movement',
                'referenceHref' => $documents[(int) $values['id']]['href'] ?? null,
            ];
        }

        return $this->page($results, $data);
    }

    /**
     * Records (prototype parity, owner 20 Dec 2026): each product's on-hand at this branch after each line, in or out of
     * any of the branch's locations (a move between two of its own locations changes nothing).
     *
     * @param  array<int, \stdClass>  $rows
     * @return array<int, string>
     */
    private function balancesAfter(User $actor, Branch $branch, array $rows): array
    {
        $ids = array_map(fn (\stdClass $row): int => (int) $row->id, $rows);
        $skuIds = array_values(array_unique(array_map(fn (\stdClass $row): int => (int) $row->inventory_sku_id, $rows)));
        if ($ids === []) {
            return [];
        }
        // Counted back from today's on-hand, so the last line always matches the stock list even where older lines are missing.
        $onHand = DB::table('inventory_stock_balances as b')->join('inventory_locations as l', 'l.id', '=', 'b.inventory_location_id')
            ->where('b.organisation_id', $actor->organisation_id)->where('l.branch_id', $branch->id)->whereIn('b.inventory_sku_id', $skuIds)
            ->groupBy('b.inventory_sku_id')->selectRaw('b.inventory_sku_id, sum(b.quantity) as quantity');
        $running = DB::table('stock_movements as m')
            ->leftJoin('inventory_locations as src', 'src.id', '=', 'm.source_location_id')
            ->leftJoin('inventory_locations as dst', 'dst.id', '=', 'm.destination_location_id')
            ->leftJoinSub($onHand, 'onhand', 'onhand.inventory_sku_id', '=', 'm.inventory_sku_id')
            ->where('m.organisation_id', $actor->organisation_id)->whereIn('m.inventory_sku_id', $skuIds)
            ->where(fn (Builder $here) => $here->where('src.branch_id', $branch->id)->orWhere('dst.branch_id', $branch->id))
            ->selectRaw('m.id, coalesce(onhand.quantity, 0) - coalesce(sum((case when dst.branch_id = ? then m.quantity else 0 end) - (case when src.branch_id = ? then m.quantity else 0 end)) over (partition by m.inventory_sku_id order by m.occurred_at desc, m.id desc rows between unbounded preceding and 1 preceding), 0) as balance', [$branch->id, $branch->id]);

        return DB::query()->fromSub($running, 'running')->whereIn('id', $ids)->pluck('balance', 'id')
            ->map(fn (mixed $balance): string => (string) $balance)->all();
    }

    private function balanceQuery(User $actor, Branch $branch): Builder
    {
        return DB::table('inventory_stock_balances as balance')
            ->join('inventory_locations as l', fn ($join) => $join->on('l.id', '=', 'balance.inventory_location_id')->on('l.organisation_id', '=', 'balance.organisation_id'))
            ->join('inventory_skus as s', fn ($join) => $join->on('s.id', '=', 'balance.inventory_sku_id')->on('s.organisation_id', '=', 'balance.organisation_id'))
            ->join('inventory_items as i', fn ($join) => $join->on('i.id', '=', 's.inventory_item_id')->on('i.organisation_id', '=', 'balance.organisation_id'))
            ->joinSub(app(InventoryBatchEligibility::class)->query($actor->organisation_id, $branch), 'batch', fn ($join) => $join->on('batch.id', '=', 'balance.inventory_batch_id')->on('batch.organisation_id', '=', 'balance.organisation_id'))
            ->where('balance.organisation_id', $actor->organisation_id)->where('l.branch_id', $branch->id)
            ->select(['balance.id', 'balance.quantity', 's.id as inventory_sku_id', 's.public_id as sku_public_id', 's.sku_code', 's.stock_unit', 's.is_active as sku_active',
                'i.generic_name', 'i.brand_name', 'i.strength', 'i.dosage_form', 'i.is_active as item_active',
                'l.name as location_name', 'l.type as location_type', 'l.is_active as location_active', 'batch.batch_number', 'batch.expiry_date', 'batch.received_at', 'batch.status as batch_status', 'batch.eligibility_reason', 'batch.hold_reason']);
    }

    /** @param array{tab:string,search:?string,location:?string,status:?string,movement_type:?string,date_from:?string,date_to:?string,batch:?string,page:int} $filters */
    private function applyCommonFilters(Builder $query, array $filters, ?int $locationId, string $localDate): void
    {
        $this->applySearch($query, $filters['search']);
        if ($locationId) {
            $query->where('balance.inventory_location_id', $locationId);
        }
        // STK-12: returned stock is never usable (STK-11), so it is never "Available"; it can also be listed by itself.
        $returns = InventoryLocation::TYPE_DISPENSARY_RETURNS;
        if ($filters['status'] === 'active') {
            $query->where('balance.quantity', '>', 0)->where('l.is_active', true)->whereNull('batch.eligibility_reason')
                ->where('l.type', '<>', $returns);
        } elseif ($filters['status'] === 'inactive') {
            $query->where(fn (Builder $unavailable) => $unavailable
                ->where('balance.quantity', '<=', 0)
                ->orWhere('l.is_active', false)
                ->orWhereNotNull('batch.eligibility_reason')
                ->orWhere('l.type', $returns));
        } elseif ($filters['status'] === 'returns') {
            $query->where('l.type', $returns);
        }
    }

    private function applySearch(Builder $query, ?string $search): void
    {
        if (! $search) {
            return;
        }
        $needle = '%'.mb_strtolower($search).'%';
        $query->where(function (Builder $match) use ($needle): void {
            $match->whereRaw('LOWER(s.sku_code) LIKE ?', [$needle])->orWhereRaw('LOWER(i.generic_name) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(COALESCE(i.brand_name, ?)) LIKE ?', ['', $needle])
                ->orWhereExists(function (Builder $mapped) use ($needle): void {
                    $mapped->selectRaw('1')->from('medicine_catalogue_inventory_skus as search_map')
                        ->join('medicine_catalogue_items as search_medicine', fn ($join) => $join->on('search_medicine.id', '=', 'search_map.medicine_catalogue_item_id')->on('search_medicine.organisation_id', '=', 'search_map.organisation_id'))
                        ->whereColumn('search_map.inventory_sku_id', 's.id')->whereColumn('search_map.organisation_id', 's.organisation_id')
                        ->where('search_map.is_active', true)->whereRaw('LOWER(search_medicine.display_name) LIKE ?', [$needle]);
                });
        });
    }

    /** @param array<mixed> $rows
     * @return list<int>
     */
    private function skuIds(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $values = (array) $row;
            $ids[] = (int) $values['inventory_sku_id'];
        }

        return array_values(array_unique($ids));
    }

    /** @param list<int> $skuIds
     * @return array<int, string>
     */
    private function medicineNames(User $actor, array $skuIds): array
    {
        if ($skuIds === []) {
            return [];
        }
        $grouped = [];
        $rows = DB::table('medicine_catalogue_inventory_skus as map')
            ->join('medicine_catalogue_items as medicine', fn ($join) => $join->on('medicine.id', '=', 'map.medicine_catalogue_item_id')->on('medicine.organisation_id', '=', 'map.organisation_id'))
            ->where('map.organisation_id', $actor->organisation_id)->where('map.is_active', true)->whereIn('map.inventory_sku_id', $skuIds)
            ->orderBy('medicine.display_name')->get(['map.inventory_sku_id', 'medicine.display_name']);
        foreach ($rows as $row) {
            $values = (array) $row;
            $grouped[(int) $values['inventory_sku_id']][] = (string) $values['display_name'];
        }

        return array_map(fn (array $names): string => implode(', ', $names), $grouped);
    }

    /** @return array{skusWithStock:int,totalBatches:int,expiredBatches:int} */
    private function summary(User $actor, Branch $branch): array
    {
        $localDate = now()->setTimezone($branch->timezone)->toDateString();
        $base = DB::table('inventory_stock_balances as balance')
            ->join('inventory_locations as l', fn ($join) => $join->on('l.id', '=', 'balance.inventory_location_id')->on('l.organisation_id', '=', 'balance.organisation_id'))
            ->joinSub(app(InventoryBatchEligibility::class)->query($actor->organisation_id, $branch), 'batch', fn ($join) => $join->on('batch.id', '=', 'balance.inventory_batch_id')->on('batch.organisation_id', '=', 'balance.organisation_id'))
            ->where('balance.organisation_id', $actor->organisation_id)->where('l.branch_id', $branch->id);

        return [
            'skusWithStock' => (clone $base)->where('balance.quantity', '>', 0)->where('l.type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)->distinct()->count('balance.inventory_sku_id'),
            'totalBatches' => (clone $base)->distinct()->count('balance.inventory_batch_id'),
            'expiredBatches' => (clone $base)->where('balance.quantity', '>', 0)->whereDate('batch.expiry_date', '<=', $localDate)->distinct()->count('balance.inventory_batch_id'),
        ];
    }

    /** @param array<string, mixed> $row */
    private function itemName(array $row): string
    {
        return collect([$row['generic_name'], $row['brand_name'], $row['strength'], $row['dosage_form']])->filter()->join(' · ');
    }

    /** @param LengthAwarePaginator<(int|string), mixed> $results
     * @param  list<array<string, mixed>>  $data
     * @return array{data:list<array<string, mixed>>,total:int,currentPage:int,lastPage:int}
     */
    private function page(LengthAwarePaginator $results, array $data): array
    {
        return ['data' => $data, 'total' => $results->total(), 'currentPage' => $results->currentPage(), 'lastPage' => $results->lastPage()];
    }

    private function quantity(string $quantity): string
    {
        $trimmed = str_contains($quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity;

        return $trimmed === '' ? '0' : $trimmed;
    }

    private function label(string $value): string
    {
        // STK-11: plain words for the returns type, as on Stock setup.
        return $value === InventoryLocation::TYPE_DISPENSARY_RETURNS ? 'Patient Returns' : str($value)->replace('_', ' ')->title()->toString();
    }
}
