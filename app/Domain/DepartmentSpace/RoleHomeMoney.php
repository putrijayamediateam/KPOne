<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Models\User;

/**
 * Clean Look money homes (Finance Officer, Branch Manager, Account Assistant): only says which demo layout to use for the page. The figures
 * are the page's existing blocks (finance money, branch today, clinic, branch money, Panel figures, supplier bills, store), each read behind
 * its own permission; nothing new is read here. A Director keeps the Director overview.
 */
final class RoleHomeMoney
{
    public function __construct(private BranchAccessService $branches) {}

    /** @return array{layout: string, branchName: string}|null */
    public function for(User $actor): ?array
    {
        $active = $this->branches->activeBranch($actor);
        if ($active === null || ! $actor->is_active || $actor->hasRole('director')) {
            return null;
        }
        $layout = match (true) {
            $actor->hasRole('finance_officer') => 'finance',
            $actor->hasRole('branch_manager') => 'branch_manager',
            $actor->hasRole('account_assistant') => 'account_assistant',
            default => null,
        };

        return $layout === null ? null : ['layout' => $layout, 'branchName' => $active->name];
    }
}
