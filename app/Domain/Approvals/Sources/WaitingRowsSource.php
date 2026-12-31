<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ListsRequests;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/** An approval source whose count, oldest and requests all read one query of what this person may decide. */
abstract class WaitingRowsSource implements ListsRequests
{
    use BuildsRequests;

    /** What waits for this person, without anything they are barred from deciding. The branch is set for a branch source. */
    abstract protected function waiting(User $actor, ?Branch $branch): Builder;

    /** The column that says when it began waiting. */
    abstract protected function since(): string;

    public function kind(): string
    {
        return self::APPROVAL;
    }

    public function routeParameters(): array
    {
        return [];
    }

    public function hasReferences(): bool
    {
        return false;
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return $this->branchScoped() && $branch === null ? 0 : $this->waiting($actor, $branch)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = $this->branchScoped() && $branch === null ? null : $this->waiting($actor, $branch)->min($this->since());

        return $at === null ? null : self::at($at);
    }

    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        return [];
    }
}
