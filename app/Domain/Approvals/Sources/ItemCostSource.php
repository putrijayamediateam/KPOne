<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Organisation\Inventory\Services\HandCostPageService;
use App\Domain\Organisation\Inventory\Services\HandCostService;
use App\Domain\Organisation\Inventory\Services\StockUnitQuantity;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A cost typed by hand waits for a second person who may see costs. */
final class ItemCostSource extends WaitingRowsSource
{
    public function key(): string
    {
        return 'item_cost';
    }

    public function label(): string
    {
        return 'Item costs to check';
    }

    public function area(): string
    {
        return 'Stock';
    }

    public function permissions(): array
    {
        return [HandCostService::CHECK];
    }

    public function branchScoped(): bool
    {
        return false;
    }

    public function route(): string
    {
        return 'inventory.hand-costs.index';
    }

    public function routeParameters(): array
    {
        return ['state' => 'waiting'];
    }

    protected function since(): string
    {
        return 'h.entered_at';
    }

    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        return DB::table('inventory_hand_costs as h')->where('h.organisation_id', $actor->organisation_id)->where('h.status', 'waiting')->where('h.entered_by_user_id', '<>', $actor->id)
            ->when(! HandCostPageService::visible($actor), fn (Builder $q) => $q->whereRaw('false'));
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = $this->waiting($actor, $branch)->join('stock_movements as m', 'm.id', '=', 'h.stock_movement_id')->join('inventory_skus as k', 'k.id', '=', 'm.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 'k.inventory_item_id')
            ->leftJoin('branches as b', 'b.id', '=', 'h.branch_id')->orderBy('h.entered_at')->orderBy('h.id')
            ->select(['h.public_id', 'h.cost_total_sen', 'h.reason_code', 'h.note', 'h.reference', 'h.entered_by_user_id', 'h.entered_at', 'h.lock_version', 'm.quantity', 'k.stock_unit', 'b.name as branch', self::itemName()])
            ->selectSub(DB::table('stock_movements as paid')->whereColumn('paid.organisation_id', 'm.organisation_id')->whereColumn('paid.inventory_sku_id', 'm.inventory_sku_id')->whereColumn('paid.id', '<>', 'm.id')
                ->where('paid.movement_type', 'purchase_receipt')->where('paid.cost_source', 'actual')->whereNotNull('paid.unit_cost_sen')->orderByDesc('paid.occurred_at')->orderByDesc('paid.id')->limit(1)->select('paid.unit_cost_sen'), 'last_paid_sen')->get();
        $name = self::people($actor, $rows->pluck('entered_by_user_id'));
        $reasons = ['supplier_invoice_found' => 'Supplier invoice found', 'opening_price_list' => 'Opening price list', 'estimate_was_wrong' => 'Estimate was wrong'];

        return array_values($rows->map(function (\stdClass $r) use ($branch, $name, $reasons): ApprovalRequest {
            $quantity = StockUnitQuantity::scaled((string) $r->quantity, true);
            $total = self::rm((int) $r->cost_total_sen);
            $each = $quantity > 0 ? 'RM '.HandCostPageService::perUnit((int) $r->cost_total_sen, $quantity).' a '.$r->stock_unit : $total;
            $url = route('inventory.hand-costs.decide', $r->public_id, false);
            $body = ['expected_branch_id' => $branch->id, 'lock_version' => (int) $r->lock_version];

            return new ApprovalRequest('cost-'.$r->public_id, 'Item cost', 'Stock', (string) $r->item, $each, $r->branch === null ? null : (string) $r->branch, self::at($r->entered_at), $each,
                array_values(array_filter([['Quantity', self::quantity($r->quantity, (string) $r->stock_unit)], ['Total cost', $total],
                    $r->last_paid_sen === null ? null : ['Last price paid', self::rm((int) $r->last_paid_sen).' a '.$r->stock_unit], ['Reason', $reasons[$r->reason_code] ?? 'Other'],
                    $r->note ? ['Note', (string) $r->note] : null, $r->reference ? ['Reference', (string) $r->reference] : null, ['Entered by', $name($r->entered_by_user_id)]])),
                ['label' => 'Costs to fill in', 'href' => $this->href()],
                self::send('Accept', $url, $body + ['status' => 'accepted']), self::send('Reject', $url, $body + ['status' => 'rejected'], [self::text('Reason')]));
        })->all());
    }
}
