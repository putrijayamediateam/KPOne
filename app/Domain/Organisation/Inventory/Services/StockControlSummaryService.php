<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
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

    /**
     * @param  array<string, mixed>|null  $period
     * @return array<string, mixed>
     */
    public function page(User $actor, ?array $period = null): array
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
            'takes' => $period === null ? [] : $this->takes((int) $actor->organisation_id, collect([$active]), $period['from'], $period['to']),
            'branchId' => $active->id, 'branchName' => $active->name, 'days' => self::DAYS, 'target' => self::TARGET, 'branches' => $rows,
            'history' => $history->map(fn ($row): array => [
                'id' => (int) $row->id, 'on' => CarbonImmutable::parse($row->created_at)->toIso8601String(), 'kind' => $row->kind, 'reason' => $row->reason,
                'item' => $row->item, 'sku' => $row->sku_code, 'batch' => $row->batch_number, 'location' => $row->location,
                'quantity' => $row->quantity, 'unit' => $row->base_unit, 'direction' => in_array($row->movement_type, $out, true) ? 'out' : 'in',
                'proposer' => $name($row->proposer_user_id) ?? 'Staff member', 'approver' => $name($row->actor_user_id) ?? 'Staff member',
            ])->values()->all(),
        ];
    }

    /**
     * Run test (owner, 21 Dec 2026, "buat semua bagi sama mcm prototype"): the prototype's Stock take cards, one per
     * branch the viewer may open (schedule, last stock take, next date or overdue), and its "Past stock takes" table.
     * shortcut: every branch takes stock weekly on Monday (the prototype has no screen to change it); add a branch
     * setting when the clinic wants another day.
     *
     * @return array{schedule: array<int, array<string, mixed>>, past: list<array<string, mixed>>}
     */
    public function stockTakes(User $actor): array
    {
        $branches = $this->branches->availableBranches($actor);
        $active = $this->branches->activeBranch($actor);
        $zone = (string) ($active?->timezone ?: config('app.timezone'));
        $today = CarbonImmutable::now($zone)->startOfDay();
        $past = $this->takes((int) $actor->organisation_id, $branches, $today->subYear()->toDateString(), $today->toDateString(), $actor);
        $schedule = $branches->map(function ($branch) use ($past, $today, $active): array {
            $last = collect($past)->firstWhere('branch', (string) $branch->name)['date'] ?? null;
            $next = $last === null ? ($today->isMonday() ? $today : $today->previous(CarbonImmutable::MONDAY)) : CarbonImmutable::parse($last)->next(CarbonImmutable::MONDAY);
            $state = $next->lessThan($today) ? 'overdue' : ($next->equalTo($today) ? 'today' : 'upcoming');

            return ['branchId' => (int) $branch->id, 'branch' => (string) $branch->name, 'frequency' => 'Weekly, Monday', 'last' => $last,
                'next' => $next->toDateString(), 'state' => $state, 'active' => $active !== null && (int) $active->id === (int) $branch->id];
        })->values()->all();
        // Owner, 21 Dec 2026 ("central store pun ialah cawangan"): the central store gets its own card, counted monthly on
        // the last Friday like the prototype. Page 11 (owner, 23 Dec 2026): shown to everyone who may see the central store, like
        // the prototype's Director view; only those who may count it can start it.
        if (GovernedStockService::mayUseCentral($actor)) {
            $last = collect($past)->firstWhere('central', true)['date'] ?? null;
            $next = $last === null ? $today->lastOfMonth(CarbonImmutable::FRIDAY) : CarbonImmutable::parse($last)->addMonthNoOverflow()->lastOfMonth(CarbonImmutable::FRIDAY);
            $state = $next->lessThan($today) ? 'overdue' : ($next->equalTo($today) ? 'today' : 'upcoming');
            array_unshift($schedule, ['branchId' => null, 'branch' => 'Central store (HQ)', 'frequency' => 'Monthly, last Friday', 'last' => $last,
                'next' => $next->toDateString(), 'state' => $state, 'active' => false, 'central' => true,
                'canStart' => $actor->can(InventoryControlService::STOCKTAKE_PERMISSION)]);
        }

        return ['schedule' => $schedule, 'past' => array_slice($past, 0, 20)];
    }

    /**
     * Owner, 21 Dec 2026 (card A, prototype "Stock take differences"): finished counts grouped as one stock take per
     * branch and branch-local day, in the period: how many items were counted, how many had a difference and the net
     * change in stock units (counted minus expected), newest first.
     *
     * @param  Collection<int, Branch>  $branches
     * @return list<array<string, mixed>>
     */
    private function takes(int $organisationId, $branches, string $from, string $to, ?User $viewer = null): array
    {
        $latest = DB::table('inventory_governed_actions')->select('case_id')->selectRaw('MAX(lock_version) as version')->groupBy('case_id');
        $counted = DB::table('inventory_governed_actions')->whereIn('action', ['counted', 'recounted'])->select('case_id')->selectRaw('MAX(lock_version) as version')->groupBy('case_id');
        $out = [];
        // Each branch's own counts, then the central store's (its locations have no branch; filed under any of these branches).
        $groups = $branches->map(fn ($b): array => ['branch' => $b, 'name' => (string) $b->name, 'code' => strtoupper((string) ($b->code ?? $b->id)), 'ids' => [(int) $b->id], 'central' => false])->values()->all();
        if ($branches->isNotEmpty()) {
            $groups[] = ['branch' => $branches->first(), 'name' => 'Central store (HQ)', 'code' => 'HQ', 'ids' => $branches->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(), 'central' => true];
        }
        foreach ($groups as $group) {
            $branch = $group['branch'];
            $zone = (string) ($branch->timezone ?: config('app.timezone'));
            $cases = DB::table('inventory_governed_cases as c')->joinSub($latest, 'latest', 'latest.case_id', '=', 'c.id')
                ->join('inventory_governed_actions as a', fn ($j) => $j->on('a.case_id', '=', 'c.id')->on('a.lock_version', '=', 'latest.version'))
                ->leftJoinSub($counted, 'cv', 'cv.case_id', '=', 'c.id')
                ->leftJoin('inventory_governed_actions as ca', fn ($j) => $j->on('ca.case_id', '=', 'c.id')->on('ca.lock_version', '=', 'cv.version'))
                ->join('inventory_locations as l', 'l.id', '=', 'c.inventory_location_id')
                ->where('c.organisation_id', $organisationId)->whereIn('c.branch_id', $group['ids'])->where('c.kind', 'count')
                ->when($group['central'], fn ($q) => $q->whereNull('l.branch_id'), fn ($q) => $q->whereNotNull('l.branch_id'))
                ->whereIn('a.state', ['posted', 'closed_zero'])
                ->where('a.created_at', '>=', CarbonImmutable::parse($from, $zone)->utc()->toDateTimeString())
                ->where('a.created_at', '<', CarbonImmutable::parse($to, $zone)->addDay()->utc()->toDateTimeString())
                ->get(['a.created_at', 'a.state', 'c.expected_quantity', 'ca.quantity as counted', 'ca.actor_user_id as counter']);
            $name = $viewer === null ? fn (): ?string => null : $this->names->resolver($viewer, $cases->pluck('counter')->filter()->map(fn (mixed $id): int => (int) $id)->unique()->values()->all());
            $days = [];
            foreach ($cases as $c) {
                $day = CarbonImmutable::parse((string) $c->created_at, 'UTC')->setTimezone($zone)->toDateString();
                $d = $days[$day] ?? ['items' => 0, 'diffs' => 0, 'net' => 0, 'by' => []];
                if ($c->counter !== null && ($who = $name((int) $c->counter)) !== null) {
                    $d['by'][$who] = true;
                }
                $d['items']++;
                $d['diffs'] += $c->state === 'posted' ? 1 : 0;
                $d['net'] += $c->counted === null ? 0 : StockUnitQuantity::scaled((string) $c->counted, true) - StockUnitQuantity::scaled((string) $c->expected_quantity, true);
                $days[$day] = $d;
            }
            ksort($days);
            $seq = [];
            foreach ($days as $day => $d) {
                // Like the prototype, ST-2612-CHR-02: the branch's second stock take of December 2026.
                // shortcut: counted within the period asked for; a period starting mid-month numbers from there.
                $month = substr(str_replace('-', '', $day), 2, 4);
                $seq[$month] = ($seq[$month] ?? 0) + 1;
                $out[] = ['ref' => 'ST-'.$month.'-'.$group['code'].'-'.str_pad((string) $seq[$month], 2, '0', STR_PAD_LEFT), 'branch' => $group['name'], 'central' => $group['central'], 'date' => $day,
                    'items' => $d['items'], 'diffs' => $d['diffs'], 'net' => StockUnitQuantity::format($d['net']), 'by' => implode(', ', array_keys($d['by']))];
            }
        }
        usort($out, fn (array $a, array $b): int => [$b['date'], $a['branch']] <=> [$a['date'], $b['branch']]);

        return $out;
    }
}
