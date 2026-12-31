<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Organisation\Inventory\Services\SupplierReturnService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A return to a supplier that waits for approval; a return of several lots is one request. */
final class SupplierReturnSource extends WaitingRowsSource
{
    public function key(): string
    {
        return 'supplier_return';
    }

    public function label(): string
    {
        return 'Supplier returns to approve';
    }

    public function area(): string
    {
        return 'Stock';
    }

    public function permissions(): array
    {
        return [SupplierReturnService::APPROVE];
    }

    public function branchScoped(): bool
    {
        return true;
    }

    public function route(): string
    {
        return 'inventory.supplier-returns';
    }

    protected function since(): string
    {
        return 'r.created_at';
    }

    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        return DB::table('inventory_supplier_returns as r')->join('inventory_supplier_return_actions as a', 'a.return_id', '=', 'r.id')
            ->where('r.organisation_id', $actor->organisation_id)->where('r.branch_id', $branch?->id)->where('a.state', 'awaiting_approval')
            ->whereRaw('a.lock_version = (select max(x.lock_version) from inventory_supplier_return_actions as x where x.return_id = r.id)')
            ->where('r.requester_user_id', '<>', $actor->id)
            ->whereRaw('(r.group_id is null or r.id = (select min(g.id) from inventory_supplier_returns as g where g.group_id = r.group_id))');
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = $this->waiting($actor, $branch)->join('inventory_suppliers as s', 's.id', '=', 'r.supplier_id')->join('inventory_goods_receipts as d', 'd.id', '=', 'r.goods_receipt_id')
            ->leftJoin('inventory_supplier_return_groups as gr', 'gr.id', '=', 'r.group_id')->orderBy('r.created_at')->orderBy('r.id')
            ->get(['r.id', 'r.group_id', 'r.return_number', 'gr.group_number', 'r.reason', 'r.supplier_reference', 'r.requester_user_id', 'r.created_at', 'a.lock_version', 's.name as supplier']);
        $groups = $rows->pluck('group_id')->filter();
        $lines = DB::table('inventory_supplier_returns as r')->join('inventory_skus as k', 'k.id', '=', 'r.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 'k.inventory_item_id')->join('inventory_batches as b', 'b.id', '=', 'r.inventory_batch_id')
            ->where(fn (Builder $q) => $q->whereIn('r.id', $rows->pluck('id'))->orWhereIn('r.group_id', $groups))->orderBy('r.id')
            ->get(['r.id', 'r.group_id', 'r.quantity', 'r.base_unit', 'b.batch_number', self::itemName()])->groupBy(fn (\stdClass $l): string => $l->group_id === null ? 'r'.$l->id : 'g'.$l->group_id);
        $name = self::people($actor, $rows->pluck('requester_user_id'));
        $reasons = ['damaged' => 'Damaged', 'short_expiry' => 'Expiry too short', 'quality_issue' => 'Quality issue', 'recall' => 'Supplier or regulator recall', 'wrong_item' => 'Wrong item', 'overstock_agreed' => 'Overstock, agreed with supplier', 'other_agreed' => 'Other, agreed with supplier'];

        return array_values($rows->map(function (\stdClass $r) use ($branch, $lines, $name, $reasons): ApprovalRequest {
            $items = $lines->get($r->group_id === null ? 'r'.$r->id : 'g'.$r->group_id, collect());
            $first = $items->first();
            $what = $items->count() === 1 && $first !== null ? self::quantity($first->quantity, (string) $first->base_unit) : self::counted($items->count(), 'item');
            $reason = $reasons[$r->reason] ?? 'Other';
            $act = fn (string $action): string => $r->group_id === null ? route('inventory.supplier-returns.act', [$r->id, $action], false) : route('inventory.supplier-return-groups.act', [$r->group_id, $action], false);
            $body = ['expected_branch_id' => $branch->id, 'lock_version' => (int) $r->lock_version];

            return new ApprovalRequest('return-'.$r->id, 'Supplier return', 'Stock', (string) $r->supplier, $what.', '.lcfirst($reason), $branch->name, self::at($r->created_at), $what,
                array_values(array_filter([['Return', (string) ($r->group_number ?? $r->return_number)],
                    ...$items->map(fn (\stdClass $i): array => [(string) $i->item, self::quantity($i->quantity, (string) $i->base_unit).', batch '.$i->batch_number])->all(),
                    ['Reason', $reason], $r->supplier_reference ? ['Supplier reference', (string) $r->supplier_reference] : null, ['Asked by', $name($r->requester_user_id)]])),
                ['label' => 'Supplier returns', 'href' => $this->href()],
                self::send('Approve', $act('approved'), $body, [], 'retry_key'),
                self::send('Reject', $act('rejected'), $body, [self::choice(['not_agreed_by_supplier' => 'Supplier has not agreed', 'stock_still_usable' => 'Stock is still usable', 'wrong_quantity' => 'Wrong quantity', 'other' => 'Other'], 'Reason', 'reason_code')], 'retry_key'));
        })->all());
    }
}
