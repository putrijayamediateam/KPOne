<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\InventoryBatch;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\InventorySku;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Models\PurchaseOrderLine;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * STK-73 (owner, 16 Dec 2026, "Hold for review"): the supplier delivered an item that is not on the purchase order. The
 * receiver records it (receiving permission); the stock goes into the order's destination under a batch hold, as a
 * quarantined receiving lot does. A Finance Officer or Director (the supplier return approvers), never the receiver,
 * then decides once: add it to the order (a new order line, ordered = received, and the hold is released) or return it
 * to the supplier (the stock leaves as adjustment_out with a credit-note reference; the hold is released). No new
 * permission; audit rows carry ids and codes only.
 */
final class UnorderedItemService
{
    public const RECORD_PERMISSION = ProcurementService::RECEIVE_PERMISSION;

    public const DECIDE_PERMISSION = 'inventory.supplier_returns.approve.branch';

    public const ADD_REASONS = ['needed', 'agreed_with_supplier'];

    public const RETURN_REASONS = ['not_needed', 'wrong_item', 'damaged', 'short_expiry'];

    private const OPEN_ORDER = [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED, PurchaseOrder::STATUS_FULLY_RECEIVED];

    public function __construct(private InventoryAuthorityService $authority, private InventoryMovementService $movements, private AuditRecorder $audit) {}

    /** @param array<string, mixed> $input */
    public function record(User $actor, PurchaseOrder $order, array $input): string
    {
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'], 'lock_version' => ['required', 'integer', 'min:1'], 'idempotency_key' => ['required', 'uuid'],
            'sku_public_id' => ['required', 'uuid'], 'quantity' => ['required', 'string', 'regex:/^\d{1,12}(?:\.\d{1,3})?$/'],
            'batch_number' => ['required', 'string', 'max:100', 'regex:/^[^\p{C}<>]+$/u'], 'expiry_date' => ['required', 'date_format:Y-m-d'],
            'delivery_reference' => ['required', 'string', 'max:120', 'regex:/^[^\p{C}\p{Zl}\p{Zp}<>]+$/u'],
        ], ['sku_public_id.required' => 'Pick the item that came.', 'quantity.regex' => 'Enter the quantity in the stock unit, up to 3 decimals.'])->validate();
        $quantity = StockUnitQuantity::format(StockUnitQuantity::scaled($data['quantity']));
        $reference = trim($data['delivery_reference']);
        $key = Str::lower($data['idempotency_key']);
        $branch = $this->authority->activeBranch($actor, $data);
        $hash = hash('sha256', json_encode([$order->id, Str::lower($data['sku_public_id']), $quantity, trim($data['batch_number']), $data['expiry_date'], $reference], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $order, $data, $quantity, $reference, $key, $branch, $hash): string {
            $actor = $this->authority->lockForBranch($actor, $branch, self::RECORD_PERMISSION);
            $order = PurchaseOrder::query()->whereKey($order->id)->where('organisation_id', $actor->organisation_id)->lockForUpdate()->firstOrFail();
            $location = InventoryLocation::query()->whereKey($order->destination_location_id)->where('organisation_id', $actor->organisation_id)->where('is_active', true)->lockForUpdate()->firstOrFail();
            abort_unless($location->branch_id === $branch->id, 404);
            $earlier = DB::table('inventory_unordered_items')->where('organisation_id', $actor->organisation_id)->where('idempotency_key', $key)->first();
            if ($earlier !== null) {
                if ((int) $earlier->recorded_by_user_id !== $actor->id || ! hash_equals((string) $earlier->request_hash, $hash)) {
                    $this->refuse('idempotency_key', 'This form was already used for a different item. Reload the page and try again.');
                }

                return (string) $earlier->public_id;
            }
            if ($order->lock_version !== (int) $data['lock_version']) {
                $this->refuse('lock_version', 'The purchase order changed. Reload and try again.');
            }
            if (! in_array($order->status, self::OPEN_ORDER, true)) {
                $this->refuse('purchase_order', 'Only an approved or received order that is not closed can take an extra item.');
            }
            $sku = InventorySku::query()->where('organisation_id', $actor->organisation_id)->where('public_id', Str::lower($data['sku_public_id']))->where('is_active', true)->lockForUpdate()->first();
            if ($sku === null) {
                $this->refuse('sku_public_id', 'Pick the item that came.');
            }
            if ($order->lines()->where('inventory_sku_id', $sku->id)->exists()) {
                $this->refuse('sku_public_id', 'This item is on the order. Receive it on its own line.');
            }
            $batch = app(ProcurementService::class)->resolveBatch($actor, $branch, $sku, ['batch_number' => trim($data['batch_number']), 'expiry_date' => $data['expiry_date']]);

            $publicId = (string) Str::uuid();
            $movement = $this->movements->recordUnorderedItem($actor, $location, $sku, $batch, $quantity, true, $publicId);
            // The same hold a quarantined receiving lot gets; a batch already held at this branch keeps its own hold.
            $state = DB::table('inventory_batch_hold_states')->where('inventory_batch_id', $batch->id)->where('branch_id', $branch->id)->first();
            $holdId = ($state->active_action_id ?? null) ? null : app(InventoryBatchHoldService::class)->act($actor, $batch->public_id, 'place', [
                'expected_branch_id' => $branch->id, 'lock_version' => $state->lock_version ?? 0, 'retry_key' => (string) Str::uuid(), 'reason' => 'other_safety',
            ]);
            $id = DB::table('inventory_unordered_items')->insertGetId([
                'public_id' => $publicId, 'organisation_id' => $actor->organisation_id, 'branch_id' => $branch->id, 'purchase_order_id' => $order->id,
                'inventory_sku_id' => $sku->id, 'inventory_batch_id' => $batch->id, 'inventory_location_id' => $location->id, 'quantity' => $quantity,
                'delivery_reference' => $reference, 'status' => 'waiting', 'in_movement_id' => $movement->id, 'hold_action_id' => $holdId,
                'recorded_by_user_id' => $actor->id, 'recorded_at' => now()->utc(), 'idempotency_key' => $key, 'request_hash' => $hash, 'lock_version' => 1,
            ]);
            abort_if($this->audit->record('inventory.unordered_item.recorded', $order, ['unordered_item_id' => $id, 'inventory_sku_id' => $sku->id, 'inventory_batch_id' => $batch->id,
                'movement_id' => $movement->id, 'hold_action_id' => $holdId], $actor, $branch) === null, 503, 'The item could not be recorded, so nothing was saved.');

            return $publicId;
        }, 3);
    }

    /** @param array<string, mixed> $input */
    public function decide(User $actor, string $itemPublicId, array $input): string
    {
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'], 'lock_version' => ['required', 'integer', 'min:1'], 'idempotency_key' => ['required', 'uuid'],
            'decision' => ['required', Rule::in(['add', 'return'])],
            'reason' => ['required', Rule::in(($input['decision'] ?? null) === 'return' ? self::RETURN_REASONS : self::ADD_REASONS)],
            'credit_note_reference' => ['nullable', 'string', 'max:120', 'regex:/^[^\p{C}\p{Zl}\p{Zp}<>]+$/u'],
        ], ['reason.required' => 'Pick a reason to continue.', 'reason.in' => 'Pick a reason to continue.'])->validate();
        $creditNote = $data['decision'] === 'return' ? (trim((string) ($data['credit_note_reference'] ?? '')) ?: null) : null;
        $key = Str::lower($data['idempotency_key']);
        $branch = $this->authority->activeBranch($actor, $data);
        $hash = hash('sha256', json_encode([Str::lower($itemPublicId), $data['decision'], $data['reason'], $creditNote], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $itemPublicId, $data, $creditNote, $key, $branch, $hash): string {
            $actor = $this->authority->lockForBranch($actor, $branch, self::DECIDE_PERMISSION);
            $candidate = DB::table('inventory_unordered_items')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->where('public_id', Str::lower($itemPublicId))->first();
            abort_unless($candidate !== null, 404);
            // Order first, then the item: the same order as receiving.
            $order = PurchaseOrder::query()->whereKey($candidate->purchase_order_id)->lockForUpdate()->firstOrFail();
            $item = DB::table('inventory_unordered_items')->where('id', $candidate->id)->lockForUpdate()->sole();
            if ($item->decision_idempotency_key !== null && hash_equals((string) $item->decision_idempotency_key, $key)) {
                if ((int) $item->decided_by_user_id !== $actor->id || ! hash_equals((string) $item->decision_hash, $hash)) {
                    $this->refuse('idempotency_key', 'This form was already used for a different decision. Reload the page and try again.');
                }

                return (string) $item->public_id;
            }
            if ((int) $item->lock_version !== (int) $data['lock_version'] || $item->status !== 'waiting') {
                $this->refuse('lock_version', 'This item changed or is already decided. Reload and try again.');
            }
            abort_if((int) $item->recorded_by_user_id === $actor->id, 403, 'A different person must decide an item you recorded.');
            $sku = InventorySku::query()->whereKey($item->inventory_sku_id)->lockForUpdate()->firstOrFail();
            $batch = InventoryBatch::query()->whereKey($item->inventory_batch_id)->lockForUpdate()->firstOrFail();
            $location = InventoryLocation::query()->whereKey($item->inventory_location_id)->lockForUpdate()->firstOrFail();

            $lineId = null;
            $movementId = null;
            if ($data['decision'] === 'add') {
                if (! in_array($order->status, self::OPEN_ORDER, true)) {
                    $this->refuse('purchase_order', 'The order is closed. Return the item to the supplier instead.');
                }
                $lineId = $this->addToOrder($order, $sku, (string) $item->quantity);
            } else {
                $movementId = $this->movements->recordUnorderedItem($actor, $location, $sku, $batch, (string) $item->quantity, false, (string) $item->public_id)->id;
            }
            // Release only the hold this item placed, and only while it is still the batch's active hold here.
            $state = DB::table('inventory_batch_hold_states')->where('inventory_batch_id', $batch->id)->where('branch_id', $branch->id)->first();
            $released = null;
            if ($item->hold_action_id !== null && $state !== null && (int) $state->active_action_id === (int) $item->hold_action_id) {
                $released = app(InventoryBatchHoldService::class)->act($actor, $batch->public_id, 'release', [
                    'expected_branch_id' => $branch->id, 'lock_version' => $state->lock_version, 'retry_key' => (string) Str::uuid(), 'reason' => 'other_approved',
                ]);
            }
            DB::table('inventory_unordered_items')->where('id', $item->id)->update([
                'status' => $data['decision'] === 'add' ? 'added' : 'returned', 'decided_by_user_id' => $actor->id, 'decided_at' => now()->utc(),
                'decision_reason' => $data['reason'], 'purchase_order_line_id' => $lineId, 'out_movement_id' => $movementId,
                'credit_note_reference' => $creditNote, 'decision_idempotency_key' => $key, 'decision_hash' => $hash, 'lock_version' => $item->lock_version + 1,
            ]);
            abort_if($this->audit->record('inventory.unordered_item.'.($data['decision'] === 'add' ? 'added' : 'returned'), $order, ['unordered_item_id' => (int) $item->id,
                'reason' => $data['reason'], 'purchase_order_line_id' => $lineId, 'movement_id' => $movementId, 'hold_release_id' => $released], $actor, $branch) === null,
                503, 'The decision could not be recorded, so nothing was saved.');

            return (string) $item->public_id;
        }, 3);
    }

    /**
     * What the PO receiving page shows at the active branch: open orders to pick from and the items not on their order.
     *
     * @return array<string, mixed>
     */
    public function page(User $actor): array
    {
        $actor = $actor->fresh()?->load(['roles.permissions', 'permissions']);
        abort_unless($actor && $actor->is_active && $actor->can('inventory.view.branch'), 403);
        $branches = app(BranchAccessService::class);
        $branch = $branches->activeBranch($actor);
        abort_unless($branch && $branches->hasEffectiveAssignment($actor, $branch), 403);
        $canRecord = $actor->can(self::RECORD_PERMISSION);
        $canDecide = $actor->can(self::DECIDE_PERMISSION);
        $orders = ! $canRecord ? collect() : DB::table('inventory_purchase_orders as p')->join('inventory_suppliers as s', 's.id', '=', 'p.supplier_id')
            ->join('inventory_locations as l', 'l.id', '=', 'p.destination_location_id')
            ->where('p.organisation_id', $actor->organisation_id)->where('l.branch_id', $branch->id)->whereIn('p.status', self::OPEN_ORDER)
            // shortcut: a branch has a handful of open orders; page this if it ever passes 100.
            ->orderByDesc('p.approved_at')->limit(100)->get(['p.public_id', 'p.order_number', 'p.lock_version', 's.name as supplier']);
        // shortcut: the 50 newest items; a page of its own if a branch ever keeps more.
        $items = $this->listed($actor, $branch)->orderByRaw("CASE WHEN u.status = 'waiting' THEN 0 ELSE 1 END")->orderByDesc('u.recorded_at')->limit(50)
            ->get(['u.public_id', 'u.status', 'u.quantity', 'u.delivery_reference', 'u.lock_version', 'u.recorded_by_user_id', 'u.recorded_at', 'u.decided_by_user_id', 'u.decided_at',
                'u.decision_reason', 'u.credit_note_reference', 'p.order_number', 's.sku_code', 's.stock_unit', 'i.generic_name', 'b.batch_number', 'b.expiry_date']);
        $name = app(InventoryStaffNames::class)->resolver($actor, $items->pluck('recorded_by_user_id')->merge($items->pluck('decided_by_user_id'))->filter()->all());
        $when = fn (?string $at): ?string => $at === null ? null : CarbonImmutable::parse($at)->setTimezone($branch->timezone)->format('j M Y, g:i A');
        $who = fn (mixed $id): ?string => $id === null ? null : ((int) $id === $actor->id ? 'You' : ($name($id) ?? 'Staff member'));

        return [
            'canRecord' => $canRecord, 'canDecide' => $canDecide, 'expectedBranchId' => $branch->id,
            'orders' => $orders->map(fn (stdClass $o): array => ['publicId' => $o->public_id, 'number' => $o->order_number, 'supplier' => $o->supplier, 'lockVersion' => (int) $o->lock_version])->values()->all(),
            'items' => $items->map(fn (stdClass $u): array => [
                'publicId' => $u->public_id, 'status' => $u->status, 'orderNumber' => $u->order_number, 'sku' => $u->sku_code, 'name' => $u->generic_name,
                'quantity' => $u->quantity, 'unit' => $u->stock_unit, 'batch' => $u->batch_number, 'expiry' => CarbonImmutable::parse($u->expiry_date)->format('j M Y'),
                'deliveryReference' => $u->delivery_reference, 'lockVersion' => (int) $u->lock_version,
                'recordedBy' => $who($u->recorded_by_user_id), 'recordedAt' => $when($u->recorded_at),
                'decidedBy' => $who($u->decided_by_user_id), 'decidedAt' => $when($u->decided_at), 'reason' => $u->decision_reason, 'creditNote' => $u->credit_note_reference,
                'canDecide' => $canDecide && $u->status === 'waiting' && (int) $u->recorded_by_user_id !== $actor->id,
            ])->values()->all(),
        ];
    }

    /** Items not on their order at the branch; the approvals source counts the waiting ones a person may decide. */
    public static function waitingFor(User $actor, Branch $branch): Builder
    {
        return DB::table('inventory_unordered_items as u')->where('u.organisation_id', $actor->organisation_id)->where('u.branch_id', $branch->id)
            ->where('u.status', 'waiting')->where('u.recorded_by_user_id', '<>', $actor->id);
    }

    private function listed(User $actor, Branch $branch): Builder
    {
        return DB::table('inventory_unordered_items as u')->join('inventory_purchase_orders as p', 'p.id', '=', 'u.purchase_order_id')
            ->join('inventory_skus as s', 's.id', '=', 'u.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->join('inventory_batches as b', 'b.id', '=', 'u.inventory_batch_id')
            ->where('u.organisation_id', $actor->organisation_id)->where('u.branch_id', $branch->id);
    }

    /** A new order line with ordered = received; a second extra of the same item grows that line. Caller holds the order lock. */
    private function addToOrder(PurchaseOrder $order, InventorySku $sku, string $quantity): int
    {
        $added = StockUnitQuantity::scaled($quantity);
        $line = PurchaseOrderLine::query()->where('purchase_order_id', $order->id)->where('inventory_sku_id', $sku->id)->lockForUpdate()->first();
        if ($line !== null) {
            $line->forceFill([
                'ordered_quantity' => StockUnitQuantity::format(StockUnitQuantity::scaled((string) $line->ordered_quantity) + $added),
                'received_quantity' => StockUnitQuantity::format(StockUnitQuantity::scaled((string) $line->received_quantity, true) + $added),
            ])->save();
        } else {
            $term = DB::table('inventory_supplier_sku_terms')->where('organisation_id', $order->organisation_id)->where('inventory_supplier_id', $order->supplier_id)
                ->where('inventory_sku_id', $sku->id)->where('is_active', true)->whereNotNull('pack_price_sen')->orderByDesc('is_preferred')->orderBy('id')->first(['pack_price_sen', 'pack_quantity']);
            $line = new PurchaseOrderLine;
            $line->forceFill([
                'public_id' => (string) Str::uuid(), 'organisation_id' => $order->organisation_id, 'purchase_order_id' => $order->id, 'inventory_sku_id' => $sku->id,
                'ordered_quantity' => $quantity, 'received_quantity' => $quantity,
                'estimated_unit_cost_sen' => $term === null ? null : RfqComparison::unitSen((int) $term->pack_price_sen, StockUnitQuantity::scaled((string) $term->pack_quantity)),
            ])->save();
        }
        $hasRemaining = $order->lines()->whereColumn('received_quantity', '<', 'ordered_quantity')->exists();
        $order->forceFill(['status' => $hasRemaining ? PurchaseOrder::STATUS_PARTIALLY_RECEIVED : PurchaseOrder::STATUS_FULLY_RECEIVED, 'lock_version' => $order->lock_version + 1])->save();

        return $line->id;
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
