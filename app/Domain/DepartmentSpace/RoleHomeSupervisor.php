<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Models\User;

/**
 * Clean Look CA Supervisor and Medical Assistant home: only says "lay the page out the supervisor way". The Medical Assistant gets
 * the same layout without the approvals desk (`approvals` false), because it decides nothing. The figures (approvals desk, branch tiles, Branch watch,
 * branch money and stock) are the page's existing blocks, each read behind its own permission; nothing new is read here.
 */
final class RoleHomeSupervisor
{
    public function __construct(private BranchAccessService $branches) {}

    /** @return array{branchName: string, approvals: bool}|null */
    public function for(User $actor): ?array
    {
        $active = $this->branches->activeBranch($actor);
        if ($active === null || ! $actor->is_active || ! $actor->hasAnyRole(['ca_supervisor', 'medical_assistant'])) {
            return null;
        }

        return ['branchName' => $active->name, 'approvals' => $actor->hasRole('ca_supervisor')];
    }
}
