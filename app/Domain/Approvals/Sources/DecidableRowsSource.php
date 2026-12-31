<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** A source whose module decides row by row (in PHP) who may decide it, worked out once per request. */
abstract class DecidableRowsSource extends WaitingRowsSource
{
    /** @var array<int, Collection<int, \stdClass>> */
    private array $decidable = [];

    abstract protected function mayDecide(User $actor, \stdClass $row): bool;

    /** @return Collection<int, \stdClass> oldest first */
    protected function decidable(User $actor, ?Branch $branch): Collection
    {
        return $this->decidable[$actor->id] ??= $this->waiting($actor, $branch)->orderBy($this->since())->get()
            ->filter(fn (\stdClass $row): bool => $this->mayDecide($actor, $row))->values();
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return $this->decidable($actor, $branch)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $first = $this->decidable($actor, $branch)->first();
        $column = last(explode('.', $this->since()));

        return $first === null ? null : self::at($first->{$column});
    }
}
