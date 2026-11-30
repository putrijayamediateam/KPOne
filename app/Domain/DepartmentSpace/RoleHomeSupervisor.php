<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Models\User;

/**
 * Clean Look CA Supervisor home: only says "lay the page out the supervisor way". The figures (approvals desk, branch tiles, Branch watch,
 * branch money and stock) are the page's existing blocks, each read behind its own permission; nothing new is read here.
 */
final class RoleHomeSupervisor
{
    public function __construct(private BranchAccessService $branches) {}

    /** @return array{branchName: string}|null */
    public function for(User $actor): ?array
    {
        $active = $this->branches->activeBranch($actor);
        if ($active === null || ! $actor->is_active || ! $actor->hasRole('ca_supervisor')) {
            return null;
        }

        return ['branchName' => $active->name];
    }
}
