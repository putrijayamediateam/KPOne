<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalItem;
use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Approvals\ListsRequests;
use App\Domain\Organisation\Inventory\Services\UnorderedItemService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;

/** STK-73: an item not on its purchase order waits on hold for a Finance Officer or Director (never the receiver). The row shows the order number. */
final class UnorderedItemSource implements ListsRequests
{
    use BuildsRequests;

    public function key(): string
    {
        return 'unordered_item';
    }

    public function label(): string
    {
        return 'Items not on the order to decide';
    }

    public function area(): string
    {
        return 'Stock';
    }

    public function kind(): string
    {
        return self::APPROVAL;
    }

    public function permissions(): array
    {
        return [UnorderedItemService::DECIDE_PERMISSION];
    }

    public function branchScoped(): bool
    {
        return true;
    }

    public function route(): string
    {
        return 'inventory.receiving';
    }

    public function routeParameters(): array
    {
        return [];
    }

    public function hasReferences(): bool
    {
        return true;
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return $branch === null ? 0 : UnorderedItemService::waitingFor($actor, $branch)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = $branch === null ? null : UnorderedItemService::waitingFor($actor, $branch)->min('u.recorded_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC');
    }

    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        if ($branch === null) {
            return [];
        }
        $href = route($this->route(), $this->routeParameters(), absolute: false);

        return array_values(UnorderedItemService::waitingFor($actor, $branch)->join('inventory_purchase_orders as p', 'p.id', '=', 'u.purchase_order_id')
            ->orderBy('u.recorded_at')->orderBy('u.id')->limit($limit)->get(['p.order_number', 'u.recorded_at'])
            ->map(fn (object $row): ApprovalItem => new ApprovalItem((string) $row->order_number, CarbonImmutable::parse((string) $row->recorded_at, 'UTC'), $href))->all());
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = UnorderedItemService::waitingFor($actor, $branch)->join('inventory_purchase_orders as p', 'p.id', '=', 'u.purchase_order_id')->join('inventory_suppliers as s', 's.id', '=', 'p.supplier_id')
            ->join('inventory_skus as k', 'k.id', '=', 'u.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 'k.inventory_item_id')->join('inventory_batches as b', 'b.id', '=', 'u.inventory_batch_id')
            ->orderBy('u.recorded_at')->orderBy('u.id')
            ->get(['u.public_id', 'u.quantity', 'u.delivery_reference', 'u.recorded_by_user_id', 'u.recorded_at', 'u.lock_version', 'p.order_number', 's.name as supplier', 'k.stock_unit', 'b.batch_number', self::itemName()]);
        $name = self::people($actor, $rows->pluck('recorded_by_user_id'));

        return array_values($rows->map(function (\stdClass $r) use ($branch, $name): ApprovalRequest {
            $quantity = self::quantity($r->quantity, (string) $r->stock_unit);
            $url = route('inventory.unordered-items.decide', $r->public_id, false);
            $body = ['expected_branch_id' => $branch->id, 'lock_version' => (int) $r->lock_version];

            return new ApprovalRequest('unordered-'.$r->public_id, 'Item not ordered', 'Stock', (string) $r->item, $quantity.' with '.$r->order_number, $branch->name, self::at($r->recorded_at), $quantity,
                [['Order', (string) $r->order_number], ['Supplier', (string) $r->supplier], ['Batch', (string) $r->batch_number], ['Delivery note', (string) $r->delivery_reference], ['Received by', $name($r->recorded_by_user_id)]],
                ['label' => 'Receiving', 'href' => $this->href()],
                self::send('Keep', $url, $body + ['decision' => 'add'], [self::choice(['needed' => 'We need it', 'agreed_with_supplier' => 'Agreed with the supplier'])]),
                self::send('Return', $url, $body + ['decision' => 'return'], [self::choice(['not_needed' => 'Not needed', 'wrong_item' => 'Wrong item', 'damaged' => 'Damaged', 'short_expiry' => 'Expiry too short']),
                    self::text('Credit note number', 'credit_note_reference', 120, false)]));
        })->all());
    }
}
