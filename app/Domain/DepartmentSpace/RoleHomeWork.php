<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Models\User;

/**
 * Clean Look work homes (Panel Officer, Store Admin): only says which demo layout to use. The figures are the page's existing blocks
 * (Panel work and figures, store requests and orders, branch stock), each read behind its own permission; nothing new is read here.
 */
final class RoleHomeWork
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
            $actor->hasRole('panel_officer') => 'panel',
            $actor->hasRole('store_admin') => 'store',
            default => null,
        };

        return $layout === null ? null : ['layout' => $layout, 'branchName' => $active->name];
    }
}
