<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalItem;
use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Approvals\ListsRequests;
use App\Domain\Organisation\Inventory\Services\GovernedStockService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * STK-5: a stock count variance, write-off or reversal that waits for approval by someone independent. The rule is
 * `GovernedStockService::act()`'s own: the approver is not the proposer, a counter or recounter (of the case or of the case it
 * reverses) and has not reported a difference on it. The two kinds have their own page, so there is one source for each.
 */
abstract class GovernedStockSource implements ListsRequests
{
    use BuildsRequests;

    /** @return list<string> the case kinds this source lists */
    abstract protected function kinds(): array;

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
        return [GovernedStockService::APPROVE];
    }

    public function branchScoped(): bool
    {
        return true;
    }

    public function routeParameters(): array
    {
        return ['state' => 'awaiting_approval'];
    }

    public function hasReferences(): bool
    {
        return false;
    }

    public function waitingFor(User $actor, Branch $branch): Builder
    {
        $latest = DB::table('inventory_governed_actions')->select('case_id')->selectRaw('MAX(lock_version) as version')->groupBy('case_id');
        $actions = fn (Builder $q) => $q->selectRaw('1')->from('inventory_governed_actions as x')
            ->whereRaw('(x.case_id = c.id or x.case_id = c.reverses_case_id)')->whereIn('x.action', ['counted', 'recounted'])->where('x.actor_user_id', $actor->id);

        return DB::table('inventory_governed_cases as c')->joinSub($latest, 'latest', 'latest.case_id', '=', 'c.id')
            ->join('inventory_governed_actions as a', fn ($j) => $j->on('a.case_id', '=', 'c.id')->on('a.lock_version', '=', 'latest.version'))
            ->where('c.organisation_id', $actor->organisation_id)->where('c.branch_id', $branch->id)
            ->whereIn('c.kind', $this->kinds())->where('a.state', 'awaiting_approval')
            ->where('c.proposer_user_id', '<>', $actor->id)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_governed_cases as o')->whereRaw('o.id = c.reverses_case_id')->where('o.proposer_user_id', $actor->id))
            ->whereNotExists($actions)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_difference_reports as rp')->whereColumn('rp.case_id', 'c.id')->where('rp.reporter_user_id', $actor->id));
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return $branch === null ? 0 : $this->waitingFor($actor, $branch)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = $branch === null ? null : $this->waitingFor($actor, $branch)->min('a.created_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC');
    }

    /** @return list<ApprovalItem> */
    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        return [];
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = $this->waitingFor($actor, $branch)->join('inventory_skus as s', 's.id', '=', 'c.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->join('inventory_batches as b', 'b.id', '=', 'c.inventory_batch_id')->join('inventory_locations as l', 'l.id', '=', 'c.inventory_location_id')
            ->orderBy('a.created_at')->orderBy('c.id')
            ->get(['c.id', 'c.kind', 'c.reason', 'c.base_unit', 'c.expected_quantity', 'c.quantity', 'c.disposal_reference', 'c.proposer_user_id', 'a.quantity as counted', 'a.actor_user_id', 'a.lock_version', 'a.created_at',
                'b.batch_number', 'b.expiry_date', 'l.name as location', self::itemName()]);
        $name = self::people($actor, $rows->pluck('proposer_user_id')->merge($rows->pluck('actor_user_id')));

        return array_values($rows->map(function (\stdClass $r) use ($branch, $name): ApprovalRequest {
            $unit = (string) $r->base_unit;
            $count = $r->kind === 'count';
            $gap = $count ? round((float) $r->counted - (float) $r->expected_quantity, 3) : 0.0;
            $quantity = $count ? self::quantity(abs($gap)).($gap < 0 ? ' missing' : ' extra') : self::quantity($r->quantity, $unit);
            $reason = ['expired' => 'Expired', 'damaged' => 'Damaged', 'contaminated' => 'Contaminated'][$r->reason] ?? 'Other';
            $where = [['Batch', (string) $r->batch_number], ...($r->expiry_date === null ? [] : [['Expiry date', self::day($r->expiry_date)]]), ['Location', (string) $r->location]];
            $body = ['expected_branch_id' => $branch->id, 'lock_version' => (int) $r->lock_version];

            return new ApprovalRequest('stock-'.$r->id, $count ? 'Stock count' : ($r->kind === 'reversal' ? 'Undo write-off' : 'Write-off'), 'Stock', (string) $r->item,
                $count ? 'Counted '.self::quantity($r->counted).', expected '.self::quantity($r->expected_quantity) : $quantity.($r->kind === 'reversal' ? ' back into stock' : ', '.lcfirst($reason)), $branch->name, self::at($r->created_at), $quantity,
                $count ? [['Expected', self::quantity($r->expected_quantity, $unit)], ['Counted', self::quantity($r->counted, $unit)], ...$where, ['Counted by', $name($r->actor_user_id)]]
                    : array_values(array_filter([...$where, $r->kind === 'reversal' ? null : ['Reason', $reason], $r->disposal_reference ? ['Disposal reference', (string) $r->disposal_reference] : null, ['Asked by', $name($r->proposer_user_id)]])),
                ['label' => $count ? 'Stock take' : 'Write-offs', 'href' => $this->href()],
                self::send('Approve', route('inventory.governed.act', [$r->id, 'approved'], false), $body, [], 'retry_key'),
                self::send('Send back', route('inventory.governed.act', [$r->id, 'returned'], false), $body, [
                    self::choice(['wrong_quantity' => 'Wrong quantity', 'wrong_batch_or_location' => 'Wrong batch or location', 'wrong_reason' => 'Wrong reason', 'not_needed' => 'Not needed', 'other' => 'Other'], 'Reason', 'return_reason'),
                    self::otherNote('return_note', 'return_reason'),
                ], 'retry_key'), $count ? [$quantity] : []);
        })->all());
    }
}
