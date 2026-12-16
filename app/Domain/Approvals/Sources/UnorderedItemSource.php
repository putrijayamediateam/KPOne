<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalItem;
use App\Domain\Approvals\ApprovalSource;
use App\Domain\Organisation\Inventory\Services\UnorderedItemService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;

/** STK-73: an item not on its purchase order waits on hold for a Finance Officer or Director (never the receiver). The row shows the order number. */
final class UnorderedItemSource implements ApprovalSource
{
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
}
