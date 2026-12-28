<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\HandCost;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Organisation-scoped cost evidence only: no stock valuation, sales, margin or COGS. */
final class HandCostPageService
{
    public function __construct(private BranchAccessService $branches, private InventoryStaffNames $names) {}

    public static function visible(User $actor): bool
    {
        return $actor->can(HandCostService::VIEW) && ($actor->can(HandCostService::ENTER) || $actor->can(HandCostService::CHECK));
    }

    /** @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function page(User $actor, array $query): array
    {
        abort_unless(self::visible($actor), 403);
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id && $this->branches->hasEffectiveAssignment($actor, $branch), 404);
        $data = Validator::make($query, ['q' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', Rule::in(['all', 'waiting', 'accepted', 'needs_cost'])], 'page' => ['nullable', 'integer', 'min:1']])->validate();
        $q = trim((string) ($data['q'] ?? ''));
        $state = (string) ($data['state'] ?? 'all');
        $base = DB::table('stock_movements as m')
            ->join('inventory_skus as s', 's.id', '=', 'm.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->join('inventory_locations as l', 'l.id', '=', 'm.destination_location_id')->leftJoin('branches as b', 'b.id', '=', 'l.branch_id')
            ->leftJoin('inventory_batches as batch', 'batch.id', '=', 'm.inventory_batch_id')
            ->where('m.organisation_id', $actor->organisation_id)
            ->where(function ($builder): void {
                $builder->where(function ($opening): void {
                    $opening->where('m.movement_type', StockMovement::TYPE_OPENING)->whereNull('m.cost_total_sen')->whereNull('m.unit_cost_sen');
                })->orWhere(function ($receipt): void {
                    $receipt->where('m.movement_type', StockMovement::TYPE_PURCHASE_RECEIPT)->whereNull('m.cost_total_sen')
                        ->where(fn ($source) => $source->whereNull('m.cost_source')->orWhere('m.cost_source', 'estimate'));
                });
            })
            ->when($q !== '', fn ($builder) => $builder->where(fn ($search) => $search->where('s.sku_code', 'ilike', '%'.$q.'%')->orWhere('i.generic_name', 'ilike', '%'.$q.'%')->orWhere('batch.batch_number', 'ilike', '%'.$q.'%')))
            ->where(function ($builder): void {
                $builder->whereNotExists(fn ($c) => $c->from('inventory_goods_receipts as r')->join('inventory_receipt_corrections as c', 'c.goods_receipt_id', '=', 'r.id')
                    ->whereColumn('r.public_id', 'm.reference_public_id')->where('m.reference_type', 'inventory_goods_receipt'))
                    ->orWhereExists(fn ($cost) => $cost->from('inventory_hand_costs as h')->whereColumn('h.stock_movement_id', 'm.id'));
            });
        $inState = fn ($builder, string $state) => $builder
            ->when($state === 'waiting' || $state === 'accepted', fn ($builder) => $builder->whereExists(fn ($cost) => $cost->from('inventory_hand_costs as h')->whereColumn('h.stock_movement_id', 'm.id')->where('h.status', $state)))
            ->when($state === 'needs_cost', fn ($builder) => $builder->whereNotExists(fn ($cost) => $cost->from('inventory_hand_costs as h')->whereColumn('h.stock_movement_id', 'm.id')->whereIn('h.status', ['waiting', 'accepted'])));
        // Design A (owner, 23 Dec 2026): a count on each status tab.
        $counts = collect(['needs_cost', 'waiting', 'accepted', 'all'])->mapWithKeys(fn (string $tab): array => [$tab => $inState(clone $base, $tab)->count()])->all();
        $rows = $inState((clone $base), $state)
            ->select(['m.*', 's.sku_code', 's.stock_unit', 'i.generic_name', 'i.strength', 'b.name as branch_name', 'batch.batch_number'])
            ->selectSub(fn ($c) => $c->from('inventory_goods_receipts as r')->join('inventory_receipt_corrections as c', 'c.goods_receipt_id', '=', 'r.id')
                ->whereColumn('r.public_id', 'm.reference_public_id')->where('m.reference_type', 'inventory_goods_receipt')->selectRaw('count(*)'), 'reversed')
            // UI parity (owner, 18 Dec 2026): the prototype's Source and Last price paid columns.
            ->selectSub(fn ($d) => $d->from('inventory_goods_receipts as r')->join('inventory_receipt_delivery_evidence as e', 'e.goods_receipt_id', '=', 'r.id')
                ->whereColumn('r.public_id', 'm.reference_public_id')->where('m.reference_type', 'inventory_goods_receipt')->limit(1)->select('e.delivery_reference'), 'delivery_reference')
            ->selectSub(fn ($p) => $p->from('stock_movements as paid')->whereColumn('paid.organisation_id', 'm.organisation_id')->whereColumn('paid.inventory_sku_id', 'm.inventory_sku_id')
                ->whereColumn('paid.id', '<>', 'm.id')->where('paid.movement_type', StockMovement::TYPE_PURCHASE_RECEIPT)->where('paid.cost_source', 'actual')->whereNotNull('paid.unit_cost_sen')
                ->orderByDesc('paid.occurred_at')->orderByDesc('paid.id')->limit(1)->select('paid.unit_cost_sen'), 'last_paid_sen')
            ->orderByDesc('m.occurred_at')->orderByDesc('m.id')->paginate(20, ['*'], 'page', (int) ($data['page'] ?? 1));
        $history = HandCost::query()->where('organisation_id', $actor->organisation_id)->whereIn('stock_movement_id', $rows->pluck('id'))
            ->orderByDesc('id')->get();
        $name = $this->names->resolver($actor, $history->pluck('entered_by_user_id')->merge($history->pluck('decided_by_user_id')));
        $zone = (string) ($branch->timezone ?: config('app.timezone'));
        $date = fn ($value): ?string => $value === null ? null : CarbonImmutable::parse($value, 'UTC')->setTimezone($zone)->format('j M Y, g:i A');
        $result = [];
        foreach ($rows as $row) {
            $costs = $history->where('stock_movement_id', $row->id);
            $waiting = $costs->firstWhere('status', 'waiting');
            $accepted = $costs->where('status', 'accepted')->sortByDesc(fn (HandCost $h): string => CarbonImmutable::parse($h->decided_at, 'UTC')->format('Y-m-d H:i:s.u').str_pad((string) $h->id, 20, '0', STR_PAD_LEFT))->first();
            $quantity = StockUnitQuantity::scaled((string) $row->quantity, true);
            $result[] = [
                'publicId' => (string) $row->public_id, 'skuCode' => (string) $row->sku_code, 'item' => trim($row->generic_name.' '.($row->strength ?? '')),
                'batch' => (string) ($row->batch_number ?? 'No batch'), 'branch' => (string) ($row->branch_name ?? 'Organisation store'),
                'date' => $date($row->occurred_at), 'quantity' => (string) $row->quantity, 'quantityScaled' => $quantity, 'unit' => (string) $row->stock_unit,
                'originalBasis' => 'Original entry: '.($row->unit_cost_sen === null ? 'No cost recorded' : ($row->cost_source === 'estimate' ? 'Estimate RM '.self::money((int) $row->unit_cost_sen).' each' : 'Pre-STK-10B cost RM '.self::money((int) $row->unit_cost_sen).' each')),
                'source' => $row->movement_type === StockMovement::TYPE_OPENING ? 'Opening stock, '.($row->branch_name ?? 'Organisation store')
                    // Run-test fix (owner, 21 Dec 2026): a delivery received against a PO carries the PO's estimate; say so.
                    : ($row->cost_source === 'estimate' && $row->unit_cost_sen !== null ? 'Delivery at the PO estimate only' : 'Delivery without a price').($row->delivery_reference ? ', '.(str_starts_with(strtoupper($row->delivery_reference), 'DO') ? '' : 'DO ').$row->delivery_reference : '').', '.($row->branch_name ?? 'Organisation store'),
                'from' => $row->movement_type === StockMovement::TYPE_OPENING ? 'Opening stock' : 'PO delivery'.($row->delivery_reference ? ' · '.$row->delivery_reference : ''),
                'lastPaidSen' => $row->last_paid_sen === null ? null : (int) $row->last_paid_sen,
                'lastPaid' => $row->last_paid_sen === null ? null : self::money((int) $row->last_paid_sen),
                'reversed' => (int) $row->reversed > 0, 'canEnter' => $actor->can(HandCostService::ENTER) && $waiting === null && (int) $row->reversed === 0,
                'acceptedId' => $accepted?->public_id,
                'history' => $costs->map(fn (HandCost $h): array => [
                    'publicId' => $h->public_id, 'status' => $h->status, 'totalSen' => $h->cost_total_sen, 'total' => self::money($h->cost_total_sen),
                    'perUnit' => self::perUnit($h->cost_total_sen, $quantity), 'reason' => $h->reason_code, 'note' => $h->note, 'reference' => $h->reference,
                    'enteredBy' => $name($h->entered_by_user_id), 'enteredAt' => $date($h->entered_at), 'decidedBy' => $name($h->decided_by_user_id), 'decidedAt' => $date($h->decided_at), 'decisionReason' => $h->decision_reason,
                    'selfEntered' => (int) $h->entered_by_user_id === $actor->id, 'version' => $h->lock_version,
                    'canCheck' => $actor->can(HandCostService::CHECK) && $h->status === 'waiting' && (int) $h->entered_by_user_id !== $actor->id,
                ])->values()->all(),
            ];
        }

        return ['expectedBranchId' => $branch->id, 'timezone' => $zone, 'banner' => StockValuationReportService::BANNER,
            'filters' => ['q' => $q, 'state' => $state], 'counts' => $counts, 'rows' => $result, 'page' => $rows->currentPage(), 'lastPage' => $rows->lastPage(), 'total' => $rows->total()];
    }

    private static function money(int $sen): string
    {
        return intdiv($sen, 100).'.'.str_pad((string) ($sen % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function perUnit(int $sen, int $quantity): string
    {
        $scaled = intdiv($sen * 100000 + intdiv($quantity, 2), $quantity);

        return intdiv($scaled, 10000).'.'.str_pad((string) ($scaled % 10000), 4, '0', STR_PAD_LEFT);
    }
}
