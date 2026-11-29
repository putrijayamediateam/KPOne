<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalItem;
use App\Domain\Approvals\ApprovalSource;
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
abstract class GovernedStockSource implements ApprovalSource
{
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
}
