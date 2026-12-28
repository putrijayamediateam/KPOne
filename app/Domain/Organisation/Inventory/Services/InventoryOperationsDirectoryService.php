<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\StaffAccessService;
use App\Domain\Organisation\BusinessDetails\BranchLetterheadAssembler;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Models\StockRequest;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Shared\PrintedPhone;
use App\Domain\Visit\Billing\Services\ExactMoney;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class InventoryOperationsDirectoryService
{
    public function __construct(private BranchAccessService $branches, private StaffAccessService $staff) {}

    /** @return array<string, mixed> */
    public function directory(User $actor): array
    {
        abort_unless($actor->is_active && $actor->can('inventory.view.branch'), 403);
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);
        $organisationId = $actor->organisation_id;
        $localDate = now()->setTimezone($branch->timezone)->toDateString();
        $mayUseWarehouse = $actor->can(ProcurementService::WAREHOUSE_PERMISSION);
        $visibleLocationIds = DB::table('inventory_locations')->where('organisation_id', $organisationId)
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query->where('branch_id', $branch->id)->when($mayUseWarehouse, fn (Builder $locations) => $locations->orWhereNull('branch_id')))
            ->select('id');
        $purchaseOrders = DB::table('inventory_purchase_orders as po')->join('inventory_suppliers as supplier', 'supplier.id', '=', 'po.supplier_id')->join('inventory_locations as location', 'location.id', '=', 'po.destination_location_id')
            ->leftJoin('inventory_purchase_requests as from_request', 'from_request.purchase_order_id', '=', 'po.id')
            ->leftJoin('inventory_rfqs as from_rfq', 'from_rfq.purchase_order_id', '=', 'po.id')
            ->where('po.organisation_id', $organisationId)->where(fn (Builder $query) => $query->where('location.branch_id', $branch->id)->when($mayUseWarehouse, fn (Builder $locations) => $locations->orWhereNull('location.branch_id')))->orderByDesc('po.created_at')->limit(50)
            ->get(['po.id', 'po.public_id as publicId', 'po.order_number as number', 'po.status', 'po.lock_version as lockVersion', 'supplier.public_id as supplierPublicId', 'supplier.name as supplier', 'location.public_id as destinationPublicId', 'location.name as destination', 'po.created_at as createdAt', 'po.created_by_user_id', 'po.submitted_by_user_id', 'po.submitted_at', 'po.approved_by_user_id', 'po.approved_at', 'from_request.request_number as fromRequest', 'from_rfq.rfq_number as fromRfq', 'po.close_kind as closeKind', 'po.short_close_reason as shortCloseReason', 'po.short_close_note as shortCloseNote', 'po.closed_by_user_id', 'po.closed_at', 'po.sent_back_reason', 'po.sent_back_by_user_id', 'po.sent_back_at']);
        $closerIds = $purchaseOrders->where('closeKind', 'short')->pluck('closed_by_user_id')->filter()->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
        $closers = $closerIds === [] ? collect() : $this->staff->visibleUsers($actor)->whereIn('id', $closerIds)->pluck('name', 'id');
        // CL3: estimated prices leave the server only for holders of the cost permission, as on the PO print.
        $mayViewCost = $actor->can(SupplierTermsService::COST_PERMISSION);
        $purchaseOrderLines = $this->purchaseOrderLines($organisationId, array_values($purchaseOrders->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()), $mayViewCost);
        $stockRequests = DB::table('inventory_stock_requests as request')->join('inventory_locations as source', 'source.id', '=', 'request.source_location_id')->join('inventory_locations as destination', 'destination.id', '=', 'request.destination_location_id')
            ->where('request.organisation_id', $organisationId)->where(fn (Builder $query) => $query->where('request.requesting_branch_id', $branch->id)->orWhere('source.branch_id', $branch->id)->orWhere('destination.branch_id', $branch->id))->orderByDesc('request.created_at')->limit(50)
            ->get(['request.id', 'request.public_id as publicId', 'request.request_number as number', 'request.status', 'request.lock_version as lockVersion', 'source.name as source', 'destination.name as destination', 'source.public_id as sourceLocationPublicId', 'destination.public_id as destinationPublicId', 'request.created_at as createdAt',
                'request.dispatched_at', 'request.requesting_branch_id', 'source.branch_id as source_branch_id', 'destination.branch_id as destination_branch_id', 'request.requested_by_user_id', 'request.requested_at', 'request.rejection_reason as rejectionReason'])
            // STK-31: a request can go to another branch; say which end this branch is (mirrors StockRequestService; the server decides).
            ->map(function (object $row) use ($actor, $branch, $mayUseWarehouse): object {
                $end = fn (mixed $branchId): bool => $branchId === null ? $mayUseWarehouse : (int) $branchId === $branch->id;
                $row->atRequesting = (int) $row->requesting_branch_id === $branch->id;
                $row->atSource = $end($row->source_branch_id);
                $row->atDestination = $end($row->destination_branch_id);
                // On the way (prototype parity, owner 20 Dec 2026): the day it was sent, in the branch's time.
                $row->sentOn = $row->dispatched_at === null ? null : CarbonImmutable::parse($row->dispatched_at, 'UTC')->setTimezone($branch->timezone)->format('j M');
                // Inventory page 15 (24 Dec 2026): the prototype's My requests (when, and whether it is one's own; transfers still carry no names, STK-6) and Withdraw.
                $row->requestedOn = CarbonImmutable::parse($row->requested_at, 'UTC')->setTimezone($branch->timezone)->format('j M');
                $row->mine = (int) $row->requested_by_user_id === $actor->id;
                $row->canWithdraw = $row->mine && $row->atRequesting && $row->status === 'requested' && $actor->can(StockRequestService::CREATE_PERMISSION);
                unset($row->requesting_branch_id, $row->source_branch_id, $row->destination_branch_id, $row->dispatched_at, $row->requested_by_user_id, $row->requested_at);

                return $row;
            });
        $stockRequestIds = array_values($stockRequests->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        // CL3: the people on each order, by name only under the staff-visibility rule ("Staff member" otherwise). Transfers
        // stay identifiers only (STK-6), so they carry no names.
        $peopleIds = $purchaseOrders->flatMap(fn (object $row): array => [$row->created_by_user_id, $row->submitted_by_user_id, $row->approved_by_user_id, $row->sent_back_by_user_id])
            ->filter()->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
        $names = $peopleIds === [] ? collect() : $this->staff->visibleUsers($actor)->whereIn('id', $peopleIds)->pluck('name', 'id');
        $person = function (mixed $userId, mixed $at) use ($names, $branch): ?array {
            if ($userId === null) {
                return null;
            }

            return [
                'name' => (string) $names->get((int) $userId, 'Staff member'),
                'on' => $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC')->setTimezone($branch->timezone)->format('j M Y'),
            ];
        };
        $stockRequestLines = $this->requestLines($organisationId, $stockRequestIds);
        $transferDifferences = $this->transferDifferences($actor, $stockRequestIds);
        $stocktakes = DB::table('inventory_stocktakes as stocktake')->join('inventory_locations as location', 'location.id', '=', 'stocktake.inventory_location_id')->where('stocktake.organisation_id', $organisationId)->whereIn('stocktake.inventory_location_id', $visibleLocationIds)->orderByDesc('stocktake.created_at')->limit(50)
            ->get(['stocktake.id', 'stocktake.public_id as publicId', 'stocktake.stocktake_number as number', 'stocktake.status', 'stocktake.lock_version as lockVersion', 'location.name as location', 'stocktake.created_at as createdAt']);
        $stocktakeLines = $this->stocktakeLines($organisationId, array_values($stocktakes->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()));

        return [
            'expectedBranchId' => $branch->id,
            'permissions' => [
                'manageSuppliers' => $actor->can(SupplierAdministrationService::PERMISSION),
                'createPurchaseOrders' => $actor->can(ProcurementService::CREATE_PERMISSION),
                'approvePurchaseOrders' => $actor->can(ProcurementService::APPROVE_PERMISSION),
                'receiveGoods' => $actor->can(ProcurementService::RECEIVE_PERMISSION),
                'createRequests' => $actor->can(StockRequestService::CREATE_PERMISSION),
                'approveRequests' => $actor->can(StockRequestService::APPROVE_PERMISSION),
                'dispatchTransfers' => $actor->can(StockRequestService::DISPATCH_PERMISSION),
                'receiveTransfers' => $actor->can(StockRequestService::RECEIVE_PERMISSION),
                'resolveTransferDifferences' => $actor->can(StockRequestService::RESOLVE_PERMISSION),
                'stocktake' => false,
                // STK-66b: the stock list's Count button shows only to people who can count.
                'count' => $actor->can(InventoryControlService::STOCKTAKE_PERMISSION),
                'adjust' => false,
                // Inventory rebuild, Menu 1: the Live stock row's Update stock menu shows only what the person may do.
                'writeOff' => $actor->can(InventoryControlService::ADJUST_PERMISSION),
                'recordUsage' => $actor->can(TreatmentUsageService::RECORD),
                'manageReorder' => $actor->can(InventoryControlService::REORDER_PERMISSION),
                // STK-48: estimated cost is cost, so the order form shows its cost fields only with cost view.
                'viewCost' => $actor->can(SupplierTermsService::COST_PERMISSION),
            ],
            // Owner, 18 Dec 2026: the weekly purchase budget, money, so only for cost holders.
            'purchaseBudget' => $mayViewCost ? app(InventoryPlanningSettingsService::class)->budget($actor, $branch->timezone) : null,
            // CL3: the letterhead for the in-page printable order preview, only for those who may already print an order.
            'orderLetterhead' => $this->orderLetterhead($actor, $branch),
            'suppliers' => app(InventoryPickerService::class)->choices($actor, $branch, 'suppliers', 'operations'),
            'locations' => app(InventoryPickerService::class)->choices($actor, $branch, 'locations', 'operations'),
            'skus' => app(InventoryPickerService::class)->choices($actor, $branch, 'skus', 'operations'),
            'batches' => app(InventoryPickerService::class)->choices($actor, $branch, 'batches', 'operations'),
            // STK-19: whoever raised or submitted an order may not approve it, or cancel it once approved.
            'purchaseOrders' => $purchaseOrders->map(function ($row) use ($purchaseOrderLines, $actor, $closers, $branch, $person, $mayViewCost): array {
                $raised = (int) $row->created_by_user_id === $actor->id || (int) $row->submitted_by_user_id === $actor->id;
                $people = [
                    'prepared' => $person($row->created_by_user_id, $row->createdAt),
                    'submitted' => $person($row->submitted_by_user_id, $row->submitted_at),
                    'approved' => $person($row->approved_by_user_id, $row->approved_at),
                ];
                // Send back (owner, 18 Dec 2026): the reason, who sent it back and when, until it is submitted again.
                $sentBack = $row->sent_back_reason === null ? null : ['reason' => (string) $row->sent_back_reason, ...($person($row->sent_back_by_user_id, $row->sent_back_at) ?? [])];
                // STK-21: who closed an order short and when, the name following the staff-visibility rule.
                $closedShort = $row->closeKind === 'short' ? [
                    'closedBy' => $closers->get((int) $row->closed_by_user_id, 'Staff member'),
                    'closedOn' => CarbonImmutable::parse((string) $row->closed_at, 'UTC')->setTimezone($branch->timezone)->format('j M Y'),
                ] : [];
                unset($row->created_by_user_id, $row->submitted_by_user_id, $row->submitted_at, $row->approved_by_user_id, $row->approved_at, $row->closed_by_user_id, $row->closed_at, $row->sent_back_reason, $row->sent_back_by_user_id, $row->sent_back_at);

                $document = $this->documentWithLines($row, $purchaseOrderLines);
                // STK-21: what is still to come on each line, worked out exactly in thousandths.
                $document['lines'] = array_map(fn (array $line): array => [...$line, 'outstandingQuantity' => StockUnitQuantity::format(
                    StockUnitQuantity::scaled((string) $line['orderedQuantity'], true) - StockUnitQuantity::scaled((string) $line['receivedQuantity'], true))], $document['lines']);

                // CL3: the estimated order total in sen for cost holders, null when any line has no estimate.
                $estimate = null;
                if ($mayViewCost) {
                    $estimate = ['totalSen' => 0, 'unpricedLines' => 0];
                    foreach ($document['lines'] as $line) {
                        $line['estimatedLineSen'] === null ? $estimate['unpricedLines']++ : $estimate['totalSen'] += $line['estimatedLineSen'];
                    }
                }

                return [...$document, ...$closedShort, 'raisedByYou' => $raised, 'people' => $people, 'estimate' => $estimate, 'sentBack' => $sentBack];
            })->all(),
            'stockRequests' => $stockRequests->map(fn ($row): array => [...$this->documentWithLines($row, $stockRequestLines), 'differences' => $transferDifferences[(int) $row->id] ?? []])->all(),
            'stocktakes' => $stocktakes->map(fn ($row): array => $this->documentWithLines($row, $stocktakeLines))->all(),
            'adjustments' => DB::table('inventory_adjustments as adjustment')->join('inventory_locations as location', 'location.id', '=', 'adjustment.inventory_location_id')->join('inventory_skus as sku', 'sku.id', '=', 'adjustment.inventory_sku_id')->join('inventory_batches as batch', 'batch.id', '=', 'adjustment.inventory_batch_id')
                ->where('adjustment.organisation_id', $organisationId)->whereIn('adjustment.inventory_location_id', $visibleLocationIds)->orderByDesc('adjustment.posted_at')->limit(50)
                ->get(['adjustment.public_id as publicId', 'adjustment.direction', 'adjustment.quantity', 'adjustment.reason_code as reasonCode', 'location.name as location', 'sku.sku_code as sku', 'batch.batch_number as batch', 'adjustment.posted_at as postedAt'])->map(fn ($row): array => (array) $row)->all(),
            'lowStock' => $this->lowStock($organisationId, $visibleLocationIds, $localDate),
            'expiringBatches' => $this->expiring($organisationId, $visibleLocationIds, $branch->timezone),
        ];
    }

    /** @return array{clinicName: string, address: string, phone: string|null}|null */
    private function orderLetterhead(User $actor, Branch $branch): ?array
    {
        if (! $actor->can(ProcurementService::CREATE_PERMISSION) && ! $actor->can(ProcurementService::APPROVE_PERMISSION)) {
            return null;
        }
        $details = app(BranchLetterheadAssembler::class)->assemble($branch, static fn (string $asset): string => '')->toArray()['details'];
        $address = implode(', ', array_filter([$details['address_line_1'] ?? '', $details['address_line_2'] ?? '', trim(($details['postcode'] ?? '').' '.($details['city'] ?? ''))], fn (?string $part): bool => $part !== null && trim($part) !== ''));

        return ['clinicName' => (string) $details['clinic_name'], 'address' => $address, 'phone' => PrintedPhone::format($details['phone'] ?? null)];
    }

    /**
     * @param  list<int>  $purchaseOrderIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function purchaseOrderLines(int $organisationId, array $purchaseOrderIds, bool $withCost = false): array
    {
        $lines = $this->groupLines(DB::table('inventory_purchase_order_lines as line')->join('inventory_skus as sku', 'sku.id', '=', 'line.inventory_sku_id')->join('inventory_items as item', 'item.id', '=', 'sku.inventory_item_id')
            ->where('line.organisation_id', $organisationId)->whereIn('line.purchase_order_id', $purchaseOrderIds)->orderBy('line.purchase_order_id')->orderBy('line.id')
            ->get(['line.purchase_order_id as parentId', 'line.public_id as publicId', 'sku.public_id as skuPublicId', 'sku.sku_code as sku', 'sku.stock_unit as stockUnit', 'line.ordered_quantity as orderedQuantity', 'line.received_quantity as receivedQuantity', 'line.not_delivered_quantity as notDeliveredQuantity', 'item.generic_name as item', 'line.estimated_unit_cost_sen']));

        // Cost never leaves the server for someone without the cost permission; holders get exact sen per unit and per line.
        return array_map(fn (array $group): array => array_map(function (array $line) use ($withCost): array {
            $unitSen = $line['estimated_unit_cost_sen'] === null ? null : (int) $line['estimated_unit_cost_sen'];
            unset($line['estimated_unit_cost_sen']);
            if (! $withCost) {
                return $line;
            }
            $quantity = StockUnitQuantity::scaled((string) $line['orderedQuantity'], true);

            return [...$line, 'estimatedUnitSen' => $unitSen, 'estimatedLineSen' => $unitSen === null || $quantity === 0 ? null : ExactMoney::line($quantity, $unitSen)];
        }, $group), $lines);
    }

    /**
     * @param  list<int>  $stockRequestIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function requestLines(int $organisationId, array $stockRequestIds): array
    {
        // The item's name and stock unit, read only (Daniel), so the person dispatching or counting a transfer
        // sees "Paracetamol 500 mg tablet" and "5 units", not only the SKU code. Purchase order lines already carry both.
        return $this->groupLines(DB::table('inventory_stock_request_lines as line')->join('inventory_skus as sku', 'sku.id', '=', 'line.inventory_sku_id')->join('inventory_items as item', 'item.id', '=', 'sku.inventory_item_id')->leftJoin('inventory_batches as batch', 'batch.id', '=', 'line.inventory_batch_id')
            ->where('line.organisation_id', $organisationId)->whereIn('line.stock_request_id', $stockRequestIds)->orderBy('line.stock_request_id')->orderBy('line.id')
            ->get(['line.stock_request_id as parentId', 'line.public_id as publicId', 'sku.public_id as skuPublicId', 'sku.sku_code as sku', 'line.requested_quantity as requestedQuantity', 'line.dispatched_quantity as dispatchedQuantity', 'line.dispatch_reason as dispatchReason', 'line.dispatch_note as dispatchNote', 'line.received_quantity as receivedQuantity', 'batch.batch_number as batch', 'sku.stock_unit as stockUnit', 'item.generic_name as item']));
    }

    /**
     * STK-6 transfer differences with their append-only resolution. Identifiers only; no staff names.
     *
     * @param  list<int>  $stockRequestIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function transferDifferences(User $actor, array $stockRequestIds): array
    {
        $mayResolve = $actor->can(StockRequestService::RESOLVE_PERMISSION);
        $activeBranchId = $this->branches->activeBranch($actor)?->id;
        $mayUseWarehouse = $actor->can(StockRequestService::WAREHOUSE_PERMISSION);
        $rows = DB::table('inventory_transfer_differences as difference')
            ->join('inventory_transfer_receipt_lines as receipt', 'receipt.id', '=', 'difference.receipt_line_id')
            ->join('inventory_stock_requests as request', 'request.id', '=', 'difference.stock_request_id')
            ->join('inventory_locations as destination', 'destination.id', '=', 'request.destination_location_id')
            ->join('inventory_skus as sku', 'sku.id', '=', 'receipt.inventory_sku_id')
            ->join('inventory_batches as batch', 'batch.id', '=', 'receipt.inventory_batch_id')
            ->leftJoin('inventory_transfer_difference_resolutions as resolution', 'resolution.difference_id', '=', 'difference.id')
            ->where('difference.organisation_id', $actor->organisation_id)->whereIn('difference.stock_request_id', $stockRequestIds)
            ->orderBy('difference.stock_request_id')->orderBy('difference.id')
            ->get(['difference.stock_request_id as parentId', 'difference.public_id as publicId', 'difference.kind', 'difference.quantity', 'receipt.base_unit as unit', 'sku.sku_code as sku', 'batch.batch_number as batch', 'difference.received_by_user_id as receivedBy', 'resolution.outcome', 'resolution.reference', 'resolution.resolved_by_user_id as resolvedBy', 'resolution.created_at as resolvedAt', 'destination.branch_id as destinationBranchId']);
        $grouped = [];
        foreach ($rows as $row) {
            $open = $row->outcome === null;
            // Mirrors StockRequestService::assertDestinationAuthority; the server still decides.
            $atDestination = $row->destinationBranchId === null ? $mayUseWarehouse : (int) $row->destinationBranchId === $activeBranchId;
            $grouped[(int) $row->parentId][] = [
                'publicId' => $row->publicId, 'kind' => $row->kind, 'quantity' => $row->quantity, 'unit' => $row->unit, 'sku' => $row->sku, 'batch' => $row->batch,
                'status' => $open ? 'open' : 'resolved', 'outcome' => $row->outcome, 'reference' => $row->reference, 'resolvedAt' => $row->resolvedAt,
                'outcomes' => StockRequestService::OUTCOMES[(string) $row->kind] ?? [],
                'canResolve' => $open && $mayResolve && $atDestination && (int) $row->receivedBy !== $actor->id,
                'receivedByYou' => (int) $row->receivedBy === $actor->id,
            ];
        }

        return $grouped;
    }

    /**
     * @param  list<int>  $stocktakeIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function stocktakeLines(int $organisationId, array $stocktakeIds): array
    {
        return $this->groupLines(DB::table('inventory_stocktake_lines as line')->join('inventory_skus as sku', 'sku.id', '=', 'line.inventory_sku_id')->join('inventory_batches as batch', 'batch.id', '=', 'line.inventory_batch_id')
            ->where('line.organisation_id', $organisationId)->whereIn('line.stocktake_id', $stocktakeIds)->orderBy('line.stocktake_id')->orderBy('line.id')
            ->get(['line.stocktake_id as parentId', 'line.public_id as publicId', 'sku.sku_code as sku', 'batch.batch_number as batch', 'line.expected_quantity as expectedQuantity', 'line.physical_quantity as physicalQuantity', 'line.variance_quantity as varianceQuantity']));
    }

    /**
     * @param  array<int, list<array<string, mixed>>>  $lines
     * @return array<string, mixed>
     */
    private function documentWithLines(object $document, array $lines): array
    {
        $values = (array) $document;
        $id = (int) $values['id'];
        unset($values['id']);

        return [...$values, 'lines' => $lines[$id] ?? []];
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return array<int, list<array<string, mixed>>>
     */
    private function groupLines(Collection $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $values = (array) $row;
            $parentId = (int) $values['parentId'];
            unset($values['parentId']);
            $grouped[$parentId][] = $values;
        }

        return $grouped;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lowStock(int $organisationId, Builder $locationIds, string $localDate): array
    {
        $availableQuantity = "COALESCE(SUM(CASE WHEN batch.status = 'available' AND batch.expiry_date > ? THEN balance.quantity ELSE 0 END), 0)";

        return array_values(DB::table('inventory_reorder_levels as reorder')->join('inventory_locations as location', 'location.id', '=', 'reorder.inventory_location_id')->join('inventory_skus as sku', 'sku.id', '=', 'reorder.inventory_sku_id')->join('inventory_items as item', 'item.id', '=', 'sku.inventory_item_id')
            ->leftJoin('inventory_stock_balances as balance', fn ($join) => $join->on('balance.organisation_id', '=', 'reorder.organisation_id')->on('balance.inventory_location_id', '=', 'reorder.inventory_location_id')->on('balance.inventory_sku_id', '=', 'reorder.inventory_sku_id'))
            ->leftJoin('inventory_batches as batch', 'batch.id', '=', 'balance.inventory_batch_id')->where('reorder.organisation_id', $organisationId)->whereIn('reorder.inventory_location_id', $locationIds)
            ->where('location.is_active', true)->where('location.type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)->where('sku.is_active', true)->where('item.is_active', true)
            ->groupBy(['reorder.id', 'location.name', 'sku.sku_code', 'sku.stock_unit', 'item.generic_name', 'reorder.reorder_level', 'reorder.max_level'])->havingRaw($availableQuantity.' <= reorder.reorder_level', [$localDate])
            ->orderByRaw('sku.sku_code COLLATE "C"')->orderBy('reorder.id')->limit(100)->selectRaw('location.name as location, sku.sku_code as sku, sku.stock_unit as "stockUnit", item.generic_name as item, reorder.reorder_level as "reorderLevel", reorder.max_level as "maxLevel", '.$availableQuantity.' as "availableQuantity"', [$localDate])->get()->map(fn ($row): array => (array) $row)->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function expiring(int $organisationId, Builder $locationIds, string $timezone): array
    {
        $today = now()->setTimezone($timezone)->toDateString();
        $until = now()->setTimezone($timezone)->addDays(90)->toDateString();

        return array_values(DB::table('inventory_stock_balances as balance')->join('inventory_locations as location', 'location.id', '=', 'balance.inventory_location_id')->join('inventory_skus as sku', 'sku.id', '=', 'balance.inventory_sku_id')
            ->join('inventory_items as item', 'item.id', '=', 'sku.inventory_item_id')->join('inventory_batches as batch', 'batch.id', '=', 'balance.inventory_batch_id')
            ->where('balance.organisation_id', $organisationId)->whereIn('balance.inventory_location_id', $locationIds)->where('balance.quantity', '>', 0)
            ->where('location.is_active', true)->where('location.type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)->where('sku.is_active', true)->where('item.is_active', true)
            ->where('batch.status', 'available')->whereDate('batch.expiry_date', '>', $today)->whereDate('batch.expiry_date', '<=', $until)
            ->orderBy('batch.expiry_date')->orderByRaw('sku.sku_code COLLATE "C"')->orderBy('balance.id')->limit(100)->get(['sku.sku_code as sku', 'sku.stock_unit as stockUnit', 'item.generic_name as item', 'batch.batch_number as batch', 'batch.expiry_date as expiryDate', 'balance.quantity', 'location.name as location'])->map(fn ($row): array => (array) $row)->all());
    }

    /**
     * Inventory rebuild, Menu 2 (owner, 15 Dec 2026): the number on the Transfer stock tab, the stock requests waiting
     * for this person among the listed ones: to approve or send at their end of the source, to receive at the
     * destination. The same permissions and ends the services check.
     *
     * @param  array<string, mixed>  $directory  the result of directory()
     */
    public static function waitingForActor(array $directory): int
    {
        $can = is_array($directory['permissions'] ?? null) ? $directory['permissions'] : [];
        $rows = is_array($directory['stockRequests'] ?? null) ? $directory['stockRequests'] : [];
        $yes = fn (array $values, string $key): bool => ($values[$key] ?? false) === true;
        $waiting = 0;
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $waiting += (int) match ($row['status'] ?? null) {
                StockRequest::STATUS_REQUESTED => $yes($can, 'approveRequests') && $yes($row, 'atSource'),
                StockRequest::STATUS_APPROVED => $yes($can, 'dispatchTransfers') && $yes($row, 'atSource'),
                StockRequest::STATUS_DISPATCHED => $yes($can, 'receiveTransfers') && $yes($row, 'atDestination'),
                default => false,
            };
        }

        return $waiting;
    }

    /**
     * Inventory build, slice 3 (owner, 18 Dec 2026, the prototype's "Waiting for you" box): what in the listed purchase
     * orders and stock requests waits for this person, by the same permissions the services check. Orders this person
     * raised or submitted never count as theirs to approve (STK-19).
     *
     * shortcut: reads the directory's latest 50 orders and requests; count in SQL if a branch ever has more open at once.
     *
     * @param  array<string, mixed>  $directory  the result of directory()
     * @return list<array{key: string, label: string, count: int, href: string}>
     */
    public static function waitingItems(array $directory): array
    {
        $can = is_array($directory['permissions'] ?? null) ? $directory['permissions'] : [];
        $orders = array_filter(is_array($directory['purchaseOrders'] ?? null) ? $directory['purchaseOrders'] : [], 'is_array');
        $count = fn (string $status, ?bool $raisedByYou = null): int => count(array_filter($orders, fn (array $order): bool => ($order['status'] ?? null) === $status
            && ($raisedByYou === null || ($order['raisedByYou'] ?? false) === $raisedByYou)));
        $approver = ($can['approvePurchaseOrders'] ?? false) === true;
        $rows = [
            ['purchase_orders_to_approve', 'Purchase orders to approve', $approver ? $count(PurchaseOrder::STATUS_SUBMITTED, false) : 0, '/inventory/purchase-orders'],
            ['purchase_order_drafts', 'Draft purchase orders to send for approval', ! $approver && ($can['createPurchaseOrders'] ?? false) === true ? $count(PurchaseOrder::STATUS_DRAFT) : 0, '/inventory/purchase-orders'],
            ['stock_requests', 'Store requests and transfers waiting for you', self::waitingForActor($directory), '/inventory/transfers'],
        ];

        return array_values(array_map(
            fn (array $row): array => ['key' => $row[0], 'label' => $row[1], 'count' => $row[2], 'href' => $row[3]],
            array_filter($rows, fn (array $row): bool => $row[2] > 0),
        ));
    }
}
