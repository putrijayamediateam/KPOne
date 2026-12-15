<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Inventory rebuild, Menu 4 (owner pick C, 15 Dec 2026): the staff delivery check. A person at the branch notes that
 * a delivery for an approved or part-received order arrived (boxes and an optional note), so the receiver knows it is
 * waiting. It never moves stock or changes the order; it is append only. A retry with the same key returns the first
 * note; the same key with different data is refused. One open note per order: a new one waits for a receipt.
 */
final class DeliveryArrivalService
{
    public const PERMISSION = 'inventory.deliveries.record.branch';

    public function __construct(private AuditRecorder $audit) {}

    /** @param array<string, mixed> $input */
    public function record(User $actor, PurchaseOrder $order, array $input): string
    {
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'],
            'boxes' => ['required', 'integer', 'min:1', 'max:999'],
            'note' => ['nullable', 'string', 'max:200'],
        ])->validate();
        $note = trim((string) ($data['note'] ?? '')) ?: null;
        $authority = app(InventoryAuthorityService::class);
        $branch = $authority->activeBranch($actor, $data);

        return DB::transaction(function () use ($actor, $order, $data, $note, $authority, $branch): string {
            $actor = $authority->lockForBranch($actor, $branch, self::PERMISSION);
            $order = PurchaseOrder::query()->whereKey($order->id)->where('organisation_id', $actor->organisation_id)->lockForUpdate()->firstOrFail();
            abort_unless(DB::table('inventory_locations')->where('id', $order->destination_location_id)->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->exists(), 404);

            $retry = DB::table('inventory_delivery_arrivals')->where('organisation_id', $actor->organisation_id)->where('recorded_by_user_id', $actor->id)->where('idempotency_key', $data['idempotency_key'])->first();
            if ($retry) {
                if ((int) $retry->purchase_order_id !== $order->id || (int) $retry->boxes !== (int) $data['boxes'] || $retry->note !== $note) {
                    $this->refuse('idempotency_key', 'This retry key belongs to a different delivery note.');
                }

                return (string) $retry->public_id;
            }
            if ($order->lock_version !== (int) $data['lock_version']) {
                $this->refuse('lock_version', 'The Purchase Order changed. Reload and review.');
            }
            if (! in_array($order->status, [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED], true)) {
                $this->refuse('purchase_order', 'Only an approved order that is still to be received can have a delivery noted.');
            }
            if ($this->openArrival($order->id) !== null) {
                $this->refuse('purchase_order', 'A delivery is already noted as waiting for this order. Receive it first.');
            }

            $publicId = (string) Str::uuid();
            DB::table('inventory_delivery_arrivals')->insert([
                'public_id' => $publicId, 'organisation_id' => $actor->organisation_id, 'branch_id' => $branch->id, 'purchase_order_id' => $order->id,
                'boxes' => (int) $data['boxes'], 'note' => $note, 'recorded_by_user_id' => $actor->id, 'recorded_at' => now()->utc(), 'idempotency_key' => $data['idempotency_key'],
            ]);
            // The note text stays out of the audit record; the record says a note was given.
            $this->audit->record('inventory.delivery_arrival.recorded', $order, ['arrival_public_id' => $publicId, 'boxes' => (int) $data['boxes'], 'has_note' => $note !== null], $actor, $branch);

            return $publicId;
        });
    }

    /** The latest note for an order that no receipt has followed yet, or null. */
    public function openArrival(int $orderId): ?stdClass
    {
        $lastReceipt = DB::table('inventory_goods_receipts')->where('purchase_order_id', $orderId)->max('received_at');

        return DB::table('inventory_delivery_arrivals')->where('purchase_order_id', $orderId)
            ->when($lastReceipt, fn ($q) => $q->where('recorded_at', '>', $lastReceipt))
            ->orderByDesc('recorded_at')->orderByDesc('id')->first();
    }

    private function refuse(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
