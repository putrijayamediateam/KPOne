<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Models\StockRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Clean Look role home for the Store admin (and anyone else who holds these permissions): "Store requests and orders". Two counts, each
 * behind the permission of the work it counts, read only and never cached. Stock figures (reorder, expiring) are the existing
 * "money and stock" card, so they are not repeated here. Counts only: no amount, no cost, no patient and no supplier name.
 *
 * - Stock requests to prepare: approved requests whose source location is this branch's own, or the central store (a location with
 *   no branch) for someone who holds the warehouse permission. Needs `inventory.transfers.dispatch.branch`.
 * - Purchase orders waiting for the Director: submitted and not yet decided, organisation-wide as the Director's own inbox is.
 *   Needs `inventory.purchase_orders.create.organisation`.
 */
final class RoleHomeStore
{
    public function __construct(private BranchAccessService $branches) {}

    /**
     * @return array{branchName: string, requests: array{count: int, href: string}|null, orders: array{count: int, href: string}|null}|null
     */
    public function for(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null || ! $actor->can('inventory.view.branch')) {
            return null;
        }
        $requests = null;
        if ($actor->can('inventory.transfers.dispatch.branch')) {
            $central = $actor->can('inventory.warehouse.organisation');
            $count = StockRequest::query()
                ->where('inventory_stock_requests.organisation_id', $actor->organisation_id)
                ->where('inventory_stock_requests.status', StockRequest::STATUS_APPROVED)
                ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('inventory_locations as l')
                    ->whereColumn('l.id', 'inventory_stock_requests.source_location_id')
                    ->where(fn ($w) => $w->where('l.branch_id', $branch->id)->when($central, fn ($c) => $c->orWhereNull('l.branch_id'))))
                ->count();
            $requests = ['count' => $count, 'href' => route('inventory.index', absolute: false)];
        }
        $orders = null;
        if ($actor->can('inventory.purchase_orders.create.organisation')) {
            $orders = [
                'count' => PurchaseOrder::query()->where('organisation_id', $actor->organisation_id)->where('status', PurchaseOrder::STATUS_SUBMITTED)->count(),
                'href' => route('inventory.index', absolute: false),
            ];
        }

        return $requests === null && $orders === null ? null : ['branchName' => $branch->name, 'requests' => $requests, 'orders' => $orders];
    }
}
