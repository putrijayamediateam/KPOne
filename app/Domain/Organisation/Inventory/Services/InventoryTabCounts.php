<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Approvals\Sources\PurchaseRequestSource;
use App\Domain\Approvals\Sources\StockVarianceSource;
use App\Domain\Approvals\Sources\StockWriteOffSource;
use App\Domain\Approvals\Sources\SupplierInvoiceSource;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Models\StockRequest;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Run-test fixes (owner, 21 Dec 2026, card A "Semua sekali, satu PR"; the prototype's blue numbers): how much work waits for
 * this person on each Inventory page at the active branch, keyed by the page key in lib/inventory-hubs.ts. The tabs add up
 * their pages. Each number follows the same rule the page's own action checks (the permission, the branch, and "not the
 * person who asked"), so a number never points at work the person cannot do. Counts only: no names, amounts or patients.
 */
final class InventoryTabCounts
{
    public function __construct(private BranchAccessService $branches) {}

    /** @return array<string, int> only the pages with something waiting */
    public function for(User $actor): array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null || ! $actor->is_active || ! $actor->can('inventory.view.branch') || $branch->organisation_id !== $actor->organisation_id) {
            return [];
        }
        $counts = [
            'reorder-levels' => $this->belowLevel($actor, $branch),
            'holds' => DB::table('inventory_batch_hold_states')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->whereNotNull('active_action_id')->count(),
            'orders' => $this->orders($actor, $branch),
            'requests' => $this->source($actor, PurchaseRequestSource::class, $branch),
            'returns' => $this->returns($actor, $branch),
            'bills' => $this->source($actor, SupplierInvoiceSource::class, $branch),
            'costs' => $actor->can(HandCostService::CHECK)
                ? DB::table('inventory_hand_costs')->where('organisation_id', $actor->organisation_id)->where('status', 'waiting')->where('entered_by_user_id', '<>', $actor->id)->count() : 0,
            'central' => $this->stockRequests($actor, $branch, StockRequest::STATUS_REQUESTED, StockRequestService::APPROVE_PERMISSION, 'source'),
            'send' => $this->stockRequests($actor, $branch, StockRequest::STATUS_APPROVED, StockRequestService::DISPATCH_PERMISSION, 'source'),
            'transfer' => $this->stockRequests($actor, $branch, StockRequest::STATUS_DISPATCHED, StockRequestService::RECEIVE_PERMISSION, 'destination'),
            'counts' => $this->source($actor, StockVarianceSource::class, $branch) + $this->countsToEnter($actor, $branch),
            'writeoffs' => $this->source($actor, StockWriteOffSource::class, $branch),
        ];

        return array_filter($counts, fn (int $count): bool => $count > 0);
    }

    /** @param class-string<PurchaseRequestSource|SupplierInvoiceSource|StockVarianceSource|StockWriteOffSource> $class */
    private function source(User $actor, string $class, Branch $branch): int
    {
        $source = app($class);

        return $actor->hasAnyPermission($source->permissions()) && $this->branches->hasEffectiveAssignment($actor, $branch) ? $source->count($actor, $branch) : 0;
    }

    /** Locations this branch works with: its own, and the central store for the warehouse team. */
    private function locations(User $actor, Branch $branch): Builder
    {
        $warehouse = $actor->can(ProcurementService::WAREHOUSE_PERMISSION);

        return DB::table('inventory_locations')->where('organisation_id', $actor->organisation_id)
            ->where(fn (Builder $q) => $q->where('branch_id', $branch->id)->when($warehouse, fn (Builder $c) => $c->orWhereNull('branch_id')))->select('id');
    }

    /** Approver: orders sent for approval by someone else. Receiver: approved orders still to come in. Creator: own drafts. */
    private function orders(User $actor, Branch $branch): int
    {
        $base = fn () => DB::table('inventory_purchase_orders')->where('organisation_id', $actor->organisation_id)->whereIn('destination_location_id', $this->locations($actor, $branch));
        $count = 0;
        if ($actor->can(ProcurementService::APPROVE_PERMISSION)) {
            // STK-19: whoever raised or submitted an order may not approve it.
            $count += $base()->where('status', PurchaseOrder::STATUS_SUBMITTED)
                ->where('created_by_user_id', '<>', $actor->id)->where(fn (Builder $q) => $q->whereNull('submitted_by_user_id')->orWhere('submitted_by_user_id', '<>', $actor->id))->count();
        } elseif ($actor->can(ProcurementService::CREATE_PERMISSION)) {
            $count += $base()->where('status', PurchaseOrder::STATUS_DRAFT)->where('created_by_user_id', $actor->id)->count();
        }
        if ($actor->can(ProcurementService::RECEIVE_PERMISSION)) {
            $count += $base()->whereIn('status', [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED])->count();
        }

        return $count;
    }

    /** Approver: returns asked by someone else. Requester: approved returns to send. */
    private function returns(User $actor, Branch $branch): int
    {
        $latest = DB::table('inventory_supplier_return_actions')->select('return_id')->selectRaw('MAX(lock_version) as version')->groupBy('return_id');
        $state = fn () => DB::table('inventory_supplier_returns as r')->joinSub($latest, 'latest', 'latest.return_id', '=', 'r.id')
            ->join('inventory_supplier_return_actions as a', fn ($j) => $j->on('a.return_id', '=', 'r.id')->on('a.lock_version', '=', 'latest.version'))
            ->where('r.organisation_id', $actor->organisation_id)->where('r.branch_id', $branch->id);
        $count = 0;
        if ($actor->can(SupplierReturnService::APPROVE)) {
            $count += $state()->where('a.state', 'awaiting_approval')->where('r.requester_user_id', '<>', $actor->id)->count();
        }
        if ($actor->can(SupplierReturnService::REQUEST)) {
            $count += $state()->where('a.state', 'approved')->count();
        }

        return $count;
    }

    private function stockRequests(User $actor, Branch $branch, string $status, string $permission, string $end): int
    {
        if (! $actor->can($permission)) {
            return 0;
        }
        $column = $end === 'source' ? 'source_location_id' : 'destination_location_id';

        return DB::table('inventory_stock_requests')->where('organisation_id', $actor->organisation_id)->where('status', $status)
            ->whereIn($column, $this->locations($actor, $branch))->count();
    }

    /** Counter: open count lines, and recounts of lines someone else counted first (the recount is by another person). */
    private function countsToEnter(User $actor, Branch $branch): int
    {
        if (! $actor->can(InventoryControlService::STOCKTAKE_PERMISSION)) {
            return 0;
        }
        // Like the prototype's "stock takes due": each ABC class with counts due and not yet started.
        $dueClasses = count(array_filter(app(CycleCountService::class)->due($actor, $branch, 1)['dueByClass'], fn (array $line): bool => ! $line['open']));
        $latest = DB::table('inventory_governed_actions')->select('case_id')->selectRaw('MAX(lock_version) as version')->groupBy('case_id');

        return $dueClasses + DB::table('inventory_governed_cases as c')->joinSub($latest, 'latest', 'latest.case_id', '=', 'c.id')
            ->join('inventory_governed_actions as a', fn ($j) => $j->on('a.case_id', '=', 'c.id')->on('a.lock_version', '=', 'latest.version'))
            ->where('c.organisation_id', $actor->organisation_id)->where('c.branch_id', $branch->id)->where('c.kind', 'count')
            ->where(fn (Builder $q) => $q->where('a.state', 'awaiting_count')->orWhere(fn (Builder $r) => $r->where('a.state', 'awaiting_recount')
                ->whereNotExists(fn (Builder $x) => $x->selectRaw('1')->from('inventory_governed_actions as f')->whereColumn('f.case_id', 'c.id')->where('f.action', 'counted')->where('f.actor_user_id', $actor->id))))
            ->count();
    }

    /** Products at or below their reorder level at this branch's locations. */
    private function belowLevel(User $actor, Branch $branch): int
    {
        $onHand = DB::table('inventory_stock_balances')->select('inventory_location_id', 'inventory_sku_id')->selectRaw('SUM(quantity) as qty')->groupBy('inventory_location_id', 'inventory_sku_id');

        return DB::table('inventory_reorder_levels as l')
            ->leftJoinSub($onHand, 'b', fn ($j) => $j->on('b.inventory_location_id', '=', 'l.inventory_location_id')->on('b.inventory_sku_id', '=', 'l.inventory_sku_id'))
            ->where('l.organisation_id', $actor->organisation_id)->whereIn('l.inventory_location_id', $this->locations($actor, $branch))
            ->where('l.reorder_level', '>', 0)->whereRaw('COALESCE(b.qty, 0) <= l.reorder_level')->count();
    }
}
