<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Inventory\Services\SupplierTermsService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A purchase order sent for approval, delivered to this branch (or to the central store for those who run it), raised by someone else. */
final class PurchaseOrderSource extends WaitingRowsSource
{
    public function key(): string
    {
        return 'purchase_order';
    }

    public function label(): string
    {
        return 'Purchase orders to approve';
    }

    public function area(): string
    {
        return 'Stock';
    }

    public function permissions(): array
    {
        return [ProcurementService::APPROVE_PERMISSION];
    }

    public function branchScoped(): bool
    {
        return true;
    }

    public function route(): string
    {
        return 'inventory.purchase-orders';
    }

    protected function since(): string
    {
        return 'o.submitted_at';
    }

    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        return DB::table('inventory_purchase_orders as o')->join('inventory_locations as l', 'l.id', '=', 'o.destination_location_id')
            ->where('o.organisation_id', $actor->organisation_id)->where('o.status', 'submitted')
            ->where(fn (Builder $q) => $q->where('l.branch_id', $branch?->id)->when($actor->can(ProcurementService::WAREHOUSE_PERMISSION), fn (Builder $or) => $or->orWhereNull('l.branch_id')))
            ->where('o.created_by_user_id', '<>', $actor->id)->where('o.submitted_by_user_id', '<>', $actor->id);
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = $this->waiting($actor, $branch)->join('inventory_suppliers as s', 's.id', '=', 'o.supplier_id')->orderBy('o.submitted_at')->orderBy('o.id')
            ->get(['o.id', 'o.public_id', 'o.order_number', 'o.lock_version', 'o.submitted_at', 'o.created_by_user_id', 's.name as supplier', 'l.name as location', 'l.branch_id']);
        $lines = DB::table('inventory_purchase_order_lines')->whereIn('purchase_order_id', $rows->pluck('id'))->groupBy('purchase_order_id')
            ->selectRaw('purchase_order_id, count(*) as items, round(sum(ordered_quantity * estimated_unit_cost_sen)) as sen, count(*) filter (where estimated_unit_cost_sen is null) as without')->get()->keyBy('purchase_order_id');
        $name = self::people($actor, $rows->pluck('created_by_user_id'));
        $seesCost = $actor->can(SupplierTermsService::COST_PERMISSION);

        return array_values($rows->map(function (\stdClass $r) use ($branch, $lines, $name, $seesCost): ApprovalRequest {
            $line = $lines->get($r->id);
            $items = self::counted((int) ($line->items ?? 0), 'item');
            $total = $seesCost && $line !== null && (int) $line->without === 0 ? self::rm((int) $line->sen) : null;
            $body = ['expected_branch_id' => $branch->id, 'lock_version' => (int) $r->lock_version];

            return new ApprovalRequest('order-'.$r->public_id, 'Purchase order', 'Stock', (string) $r->order_number, $r->supplier.', '.($total ?? $items), $r->branch_id === null ? null : $branch->name, self::at($r->submitted_at), $total ?? $items,
                array_values(array_filter([['Supplier', (string) $r->supplier], ['Items', $items], $total === null ? null : ['Estimated total', $total], ['Prepared by', $name($r->created_by_user_id)], ['Deliver to', (string) $r->location]])),
                ['label' => 'Purchase orders', 'href' => $this->href()],
                self::send('Approve', route('inventory.purchase-orders.approve', $r->public_id, false), $body, [], null),
                self::send('Send back', route('inventory.purchase-orders.send-back', $r->public_id, false), $body, [self::text('Reason', 'reason', 500)], null));
        })->all());
    }
}
