<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Inventory rebuild, Menu 4 (PO receiving, 15 Dec 2026): read only. The receiving log lists every posted goods receipt
 * into this branch's locations (who, when, which order and supplier, the lines with batch and expiry, and the
 * delivery-order photos for the people who may open them), filtered by supplier and branch-local dates. The counts
 * are the strip above the receiving tabs: orders to receive, part received, and exception reviews still open.
 */
final class ReceivingLogService
{
    private const PER_PAGE = 25;

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(User $actor, array $query): array
    {
        [$actor, $branch, $locations] = $this->scope($actor);
        $data = Validator::make($query, [
            'supplier' => ['sometimes', 'nullable', 'uuid'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
        ])->validate();

        $receipts = DB::table('inventory_goods_receipts as r')
            ->join('inventory_purchase_orders as p', 'p.id', '=', 'r.purchase_order_id')
            ->join('inventory_suppliers as s', 's.id', '=', 'p.supplier_id')
            ->leftJoin('inventory_receipt_delivery_evidence as e', 'e.goods_receipt_id', '=', 'r.id')
            ->where('r.organisation_id', $actor->organisation_id)
            ->whereIn('p.destination_location_id', $locations === [] ? [0] : $locations)
            ->when($data['supplier'] ?? null, fn ($q, $supplier) => $q->where('s.public_id', $supplier))
            ->when($data['from'] ?? null, fn ($q, $from) => $q->where('r.received_at', '>=', CarbonImmutable::parse($from, $branch->timezone)->startOfDay()->utc()))
            ->when($data['to'] ?? null, fn ($q, $to) => $q->where('r.received_at', '<', CarbonImmutable::parse($to, $branch->timezone)->addDay()->startOfDay()->utc()))
            ->orderByDesc('r.received_at')->orderByDesc('r.id')
            ->paginate(self::PER_PAGE, ['r.id', 'r.public_id', 'r.received_at', 'r.received_by_user_id', 'p.id as order_id', 'p.public_id as order_public_id', 'p.order_number', 'p.status as order_status', 's.name as supplier', 'e.delivery_reference'], 'page', (int) ($data['page'] ?? 1));

        $ids = collect($receipts->items())->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $lines = $ids === [] ? collect() : DB::table('inventory_goods_receipt_lines as l')
            ->join('inventory_skus as k', 'k.id', '=', 'l.inventory_sku_id')
            ->join('inventory_items as i', 'i.id', '=', 'k.inventory_item_id')
            ->leftJoin('inventory_batches as b', 'b.id', '=', 'l.inventory_batch_id')
            ->whereIn('l.goods_receipt_id', $ids)->orderBy('l.id')
            ->get(['l.goods_receipt_id', 'k.sku_code', 'k.stock_unit', 'i.generic_name', 'b.batch_number', 'b.expiry_date', 'l.quantity'])
            ->groupBy('goods_receipt_id');
        // Owner, 24 Dec 2026: the prototype's note, Complete or Part received with the lines still to come.
        $orderIds = collect($receipts->items())->pluck('order_id')->unique()->all();
        $toCome = $orderIds === [] ? collect() : DB::table('inventory_purchase_order_lines')->whereIn('purchase_order_id', $orderIds)
            ->whereColumn('received_quantity', '<', 'ordered_quantity')->groupBy('purchase_order_id')
            ->selectRaw('purchase_order_id, count(*) as n')->pluck('n', 'purchase_order_id');
        $name = app(InventoryStaffNames::class)->resolver($actor, collect($receipts->items())->pluck('received_by_user_id'));
        $photos = $actor->canAny(ReceiptPhotoService::VIEW_PERMISSIONS) ? app(ReceiptPhotoService::class)->linksFor($ids) : [];

        return [
            'rows' => collect($receipts->items())->map(fn ($r): array => [
                'publicId' => $r->public_id,
                'orderPublicId' => $r->order_public_id,
                'orderNumber' => $r->order_number,
                'supplier' => $r->supplier,
                'deliveryReference' => $r->delivery_reference,
                'orderNote' => match ($r->order_status) {
                    PurchaseOrder::STATUS_FULLY_RECEIVED, PurchaseOrder::STATUS_CLOSED => 'Complete',
                    PurchaseOrder::STATUS_PARTIALLY_RECEIVED => 'Part received, '.($n = (int) ($toCome[$r->order_id] ?? 0)).' '.($n === 1 ? 'line' : 'lines').' to come',
                    default => null,
                },
                'receivedAt' => CarbonImmutable::parse($r->received_at)->setTimezone($branch->timezone)->format('j M Y, g:i A'),
                'receivedBy' => (int) $r->received_by_user_id === $actor->id ? 'You' : ($name($r->received_by_user_id) ?? 'Staff member'),
                'lines' => ($lines->get($r->id) ?? collect())->map(fn ($l): array => [
                    'name' => $l->generic_name,
                    'sku' => $l->sku_code,
                    'batch' => $l->batch_number,
                    'expiry' => $l->expiry_date === null ? null : CarbonImmutable::parse($l->expiry_date)->format('j M Y'),
                    'quantity' => rtrim(rtrim((string) $l->quantity, '0'), '.'),
                    'unit' => $l->stock_unit,
                ])->values()->all(),
                'photos' => $photos[(int) $r->id] ?? [],
            ])->all(),
            'page' => $receipts->currentPage(),
            'lastPage' => $receipts->lastPage(),
            'total' => $receipts->total(),
            'filters' => ['supplier' => $data['supplier'] ?? null, 'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null],
            'suppliers' => DB::table('inventory_suppliers')->where('organisation_id', $actor->organisation_id)->orderBy('name')->get(['public_id as value', 'name as label'])->map(fn ($s): array => (array) $s)->all(),
        ];
    }

    /**
     * Menu 4, option C: the orders still to receive at this branch, each with the delivery note staff left when it
     * arrived (if no receipt has followed it yet), and whether this person may note a delivery.
     *
     * @return array{canRecord: bool, expectedBranchId: int, orders: array<int, array<string, mixed>>}
     */
    public function arrivals(User $actor): array
    {
        [$actor, $branch, $locations] = $this->scope($actor);
        $orders = DB::table('inventory_purchase_orders as p')->join('inventory_suppliers as s', 's.id', '=', 'p.supplier_id')
            ->where('p.organisation_id', $actor->organisation_id)->whereIn('p.destination_location_id', $locations === [] ? [0] : $locations)
            ->whereIn('p.status', [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED])
            // shortcut: a branch has a handful of open orders; page this if it ever passes 100.
            ->orderBy('p.approved_at')->limit(100)
            ->get(['p.id', 'p.public_id', 'p.order_number', 'p.status', 'p.lock_version', 's.name as supplier']);
        $service = app(DeliveryArrivalService::class);
        $open = $orders->mapWithKeys(fn ($o): array => [(int) $o->id => $service->openArrival((int) $o->id)]);
        $name = app(InventoryStaffNames::class)->resolver($actor, $open->filter()->pluck('recorded_by_user_id'));

        return [
            'canRecord' => $actor->can(DeliveryArrivalService::PERMISSION),
            'expectedBranchId' => $branch->id,
            'orders' => $orders->map(function ($o) use ($open, $name, $actor, $branch): array {
                $arrival = $open[(int) $o->id] ?? null;

                return [
                    'publicId' => $o->public_id, 'number' => $o->order_number, 'supplier' => $o->supplier, 'lockVersion' => (int) $o->lock_version,
                    'partReceived' => $o->status === PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                    'arrival' => $arrival === null ? null : [
                        'boxes' => (int) $arrival->boxes, 'note' => $arrival->note,
                        'by' => (int) $arrival->recorded_by_user_id === $actor->id ? 'You' : ($name($arrival->recorded_by_user_id) ?? 'Staff member'),
                        'at' => CarbonImmutable::parse($arrival->recorded_at)->setTimezone($branch->timezone)->format('j M Y, g:i A'),
                    ],
                ];
            })->values()->all(),
        ];
    }

    /** @return array{toReceive: int, partReceived: int, problemsOpen: int} */
    public function counts(User $actor): array
    {
        [$actor, $branch, $locations] = $this->scope($actor);
        $orders = DB::table('inventory_purchase_orders')->where('organisation_id', $actor->organisation_id)->whereIn('destination_location_id', $locations === [] ? [0] : $locations)
            ->selectRaw('count(*) FILTER (WHERE status = ?) AS approved, count(*) FILTER (WHERE status = ?) AS partial', [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED])->first();
        // Open = sent for approval and not yet posted by the receiver (approved or not).
        $open = DB::table('inventory_receiving_reviews as r')->leftJoin('inventory_receiving_consumptions as c', 'c.review_id', '=', 'r.id')
            ->where('r.organisation_id', $actor->organisation_id)->where('r.branch_id', $branch->id)->where('r.kind', 'receipt')->whereNull('c.id')->count();

        return ['toReceive' => (int) $orders?->approved, 'partReceived' => (int) $orders?->partial, 'problemsOpen' => $open];
    }

    /** @return array{0: User, 1: Branch, 2: array<int, int>} */
    private function scope(User $actor): array
    {
        $actor = $actor->fresh()?->load(['roles.permissions', 'permissions']);
        abort_unless($actor && $actor->is_active && $actor->can('inventory.view.branch'), 403);
        $branches = app(BranchAccessService::class);
        $branch = $branches->activeBranch($actor);
        abort_unless($branch && $branches->hasEffectiveAssignment($actor, $branch), 403);

        return [$actor, $branch, DB::table('inventory_locations')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->pluck('id')->map(fn ($id): int => (int) $id)->values()->all()];
    }
}
