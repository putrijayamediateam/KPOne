<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalItem;
use App\Domain\Approvals\ApprovalSource;
use App\Domain\Clinical\Dispensary\Services\DispensaryReturnService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * DSP-7: a medicine return waits for a CA Supervisor to check it once, never the person who recorded it. Same rule as the Returns to
 * check page (`DispensaryReturnService::canCheckReturns` and its waiting list): a branch source, counted only for someone who may check.
 * A row shows no reference, because a return has no document number of its own.
 */
final class DispensaryReturnSource implements ApprovalSource
{
    public function key(): string
    {
        return 'dispensary_return';
    }

    public function label(): string
    {
        return 'Medicine returns to check';
    }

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
        return [DispensaryReturnService::CHECK];
    }

    public function branchScoped(): bool
    {
        return true;
    }

    public function route(): string
    {
        return 'dispensary.returns-to-check';
    }

    public function routeParameters(): array
    {
        return [];
    }

    public function hasReferences(): bool
    {
        return false;
    }

    /** The page's own waiting list (no check yet) at the branch, without returns this person recorded. */
    public static function waitingFor(User $actor, Branch $branch): Builder
    {
        return DB::table('dispensary_returns as r')->where('r.organisation_id', $actor->organisation_id)->where('r.branch_id', $branch->id)
            ->whereNotExists(fn ($w) => $w->selectRaw('1')->from('dispensary_return_checks as k')->whereColumn('k.dispensary_return_id', 'r.id'))
            ->where('r.recorded_by_user_id', '<>', $actor->id);
    }

    private function mayCheck(User $actor): bool
    {
        return $actor->can('dispensary.view.branch') && app(DispensaryReturnService::class)->canCheckReturns($actor);
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return $branch === null || ! $this->mayCheck($actor) ? 0 : self::waitingFor($actor, $branch)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = $branch === null || ! $this->mayCheck($actor) ? null : self::waitingFor($actor, $branch)->min('r.recorded_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC');
    }

    /** @return list<ApprovalItem> */
    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        return [];
    }
}
