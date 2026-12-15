<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Inventory rebuild, Menu 5 (owner, 15 Dec 2026): the prototype's Stock management tab, read only. Count accuracy
 * against a 98% target, posted count differences and write-offs by branch, and the latest posted adjustments, all
 * from the governed count and write-off records. It changes nothing and shows no cost.
 */
final class StockControlSummaryService
{
    public const DAYS = 90;

    public const TARGET = 98;

    private const HISTORY = 25;

    public function __construct(private BranchAccessService $branches, private InventoryStaffNames $names) {}

    /** @return array<string, mixed> */
    public function page(User $actor): array
    {
        $actor = $actor->fresh()?->load(['roles.permissions', 'permissions']);
        abort_unless($actor && $actor->is_active && $actor->can(GovernedStockService::APPROVE), 403);
        $active = $this->branches->activeBranch($actor);
        abort_unless($active && $this->branches->hasEffectiveAssignment($actor, $active), 403);
        $branches = $this->branches->availableBranches($actor);
        $ids = $branches->pluck('id')->all();
        $since = now()->subDays(self::DAYS);

        // A count is finished when its newest step matched (closed_zero) or found a difference to approve or post.
        $latest = DB::table('inventory_governed_actions')->select('case_id')->selectRaw('MAX(lock_version) as version')->groupBy('case_id');
        $counts = DB::table('inventory_governed_cases as c')->joinSub($latest, 'latest', 'latest.case_id', '=', 'c.id')
            ->join('inventory_governed_actions as a', fn ($j) => $j->on('a.case_id', '=', 'c.id')->on('a.lock_version', '=', 'latest.version'))
            ->where('c.organisation_id', $actor->organisation_id)->whereIn('c.branch_id', $ids)->where('c.kind', 'count')
            ->whereIn('a.state', ['closed_zero', 'awaiting_approval', 'posted'])->where('a.created_at', '>=', $since)
            ->groupBy('c.branch_id')->selectRaw("c.branch_id, COUNT(*) as finished, SUM(CASE WHEN a.state = 'closed_zero' THEN 1 ELSE 0 END) as matched")
            ->get()->keyBy('branch_id');
        $posted = DB::table('inventory_governed_actions as a')->join('inventory_governed_cases as c', 'c.id', '=', 'a.case_id')
            ->where('c.organisation_id', $actor->organisation_id)->whereIn('c.branch_id', $ids)->where('a.action', 'approved')->where('a.created_at', '>=', $since)
            ->groupBy('c.branch_id')->selectRaw("c.branch_id, SUM(CASE WHEN c.kind = 'count' THEN 1 ELSE 0 END) as differences, SUM(CASE WHEN c.kind = 'writeoff' THEN 1 ELSE 0 END) as writeoffs, SUM(CASE WHEN c.kind = 'reversal' THEN 1 ELSE 0 END) as reversals")
            ->get()->keyBy('branch_id');

        $rows = $branches->map(function ($branch) use ($counts, $posted): array {
            $count = $counts->get($branch->id);
            $finished = (int) ($count->finished ?? 0);
            $matched = (int) ($count->matched ?? 0);
            $post = $posted->get($branch->id);

            return [
                'branchId' => $branch->id, 'branch' => $branch->name, 'finished' => $finished, 'matched' => $matched,
                // No finished counts means no accuracy yet, never 0% or 100%.
                'accuracy' => $finished === 0 ? null : round($matched * 100 / $finished, 1),
                'differences' => (int) ($post->differences ?? 0), 'writeoffs' => (int) ($post->writeoffs ?? 0), 'reversals' => (int) ($post->reversals ?? 0),
            ];
        })->values()->all();

        $history = DB::table('inventory_governed_actions as a')->join('inventory_governed_cases as c', 'c.id', '=', 'a.case_id')->join('stock_movements as m', 'm.id', '=', 'a.movement_id')
            ->join('inventory_skus as s', 's.id', '=', 'c.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->join('inventory_batches as b', 'b.id', '=', 'c.inventory_batch_id')->join('inventory_locations as l', 'l.id', '=', 'c.inventory_location_id')
            ->where('c.organisation_id', $actor->organisation_id)->where('c.branch_id', $active->id)->where('a.action', 'approved')
            ->orderByDesc('a.id')->limit(self::HISTORY)
            ->get(['a.id', 'a.created_at', 'a.quantity', 'a.actor_user_id', 'c.proposer_user_id', 'c.kind', 'c.reason', 'c.base_unit', 'm.movement_type', 's.sku_code', 'i.generic_name as item', 'b.batch_number', 'l.name as location']);
        $name = $this->names->resolver($actor, $history->flatMap(fn ($row): array => [(int) $row->actor_user_id, (int) $row->proposer_user_id])->unique()->values()->all());
        $out = [StockMovement::TYPE_STOCKTAKE_LOSS, StockMovement::TYPE_ADJUSTMENT_OUT, StockMovement::TYPE_EXPIRY_WRITEOFF, StockMovement::TYPE_STOCK_WRITEOFF];

        return [
            'branchId' => $active->id, 'branchName' => $active->name, 'days' => self::DAYS, 'target' => self::TARGET, 'branches' => $rows,
            'history' => $history->map(fn ($row): array => [
                'id' => (int) $row->id, 'on' => CarbonImmutable::parse($row->created_at)->toIso8601String(), 'kind' => $row->kind, 'reason' => $row->reason,
                'item' => $row->item, 'sku' => $row->sku_code, 'batch' => $row->batch_number, 'location' => $row->location,
                'quantity' => $row->quantity, 'unit' => $row->base_unit, 'direction' => in_array($row->movement_type, $out, true) ? 'out' : 'in',
                'proposer' => $name($row->proposer_user_id) ?? 'Staff member', 'approver' => $name($row->actor_user_id) ?? 'Staff member',
            ])->values()->all(),
        ];
    }
}
