<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Organisation\Inventory\Services\StockRequestService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A store request of this branch that waits for approval, when its source is one this person may take stock from. */
final class StoreRequestSource extends WaitingRowsSource
{
    public function key(): string
    {
        return 'store_request';
    }

    public function label(): string
    {
        return 'Store requests to approve';
    }

    public function area(): string
    {
        return 'Stock';
    }

    public function permissions(): array
    {
        return [StockRequestService::APPROVE_PERMISSION];
    }

    public function branchScoped(): bool
    {
        return true;
    }

    public function route(): string
    {
        return 'inventory.transfers';
    }

    protected function since(): string
    {
        return 'r.requested_at';
    }

    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        return DB::table('inventory_stock_requests as r')->join('inventory_locations as f', 'f.id', '=', 'r.source_location_id')
            ->where('r.organisation_id', $actor->organisation_id)->where('r.requesting_branch_id', $branch?->id)->where('r.status', 'requested')
            ->where(fn (Builder $q) => $q->where('f.branch_id', $branch?->id)->when($actor->can(StockRequestService::WAREHOUSE_PERMISSION), fn (Builder $or) => $or->orWhereNull('f.branch_id')))
            // Nobody decides what they asked for themselves (owner's rule for this page).
            ->where('r.requested_by_user_id', '<>', $actor->id);
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = $this->waiting($actor, $branch)->join('inventory_locations as t', 't.id', '=', 'r.destination_location_id')->orderBy('r.requested_at')->orderBy('r.id')
            ->get(['r.id', 'r.public_id', 'r.request_number', 'r.lock_version', 'r.requested_at', 'r.requested_by_user_id', 'f.name as source', 't.name as destination']);
        $lines = DB::table('inventory_stock_request_lines as x')->join('inventory_skus as k', 'k.id', '=', 'x.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 'k.inventory_item_id')
            ->whereIn('x.stock_request_id', $rows->pluck('id'))->orderBy('x.id')->get(['x.stock_request_id', 'x.requested_quantity', 'k.stock_unit', self::itemName()])->groupBy('stock_request_id');
        $name = self::people($actor, $rows->pluck('requested_by_user_id'));

        return array_values($rows->map(function (\stdClass $r) use ($branch, $lines, $name): ApprovalRequest {
            $items = $lines->get($r->id, collect());
            $count = self::counted($items->count(), 'item');
            $body = ['expected_branch_id' => $branch->id, 'lock_version' => (int) $r->lock_version];

            return new ApprovalRequest('store-'.$r->public_id, 'Store request', 'Stock', (string) $r->request_number, $count.' from '.$r->source, $branch->name, self::at($r->requested_at), $count,
                [...$items->map(fn (\stdClass $i): array => [(string) $i->item, self::quantity($i->requested_quantity, (string) $i->stock_unit)])->all(),
                    ['From', (string) $r->source], ['Deliver to', (string) $r->destination], ['Asked by', $name($r->requested_by_user_id)]],
                ['label' => 'Transfers', 'href' => $this->href()],
                self::send('Approve', route('inventory.stock-requests.approve', $r->public_id, false), $body, [], null),
                self::send('Reject', route('inventory.stock-requests.reject', $r->public_id, false), $body, [self::text('Reason', 'reason', 300)], null));
        })->all());
    }
}
