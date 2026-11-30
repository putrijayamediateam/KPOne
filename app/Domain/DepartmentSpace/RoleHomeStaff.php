<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Models\User;

/**
 * Clean Look staff homes (HR Manager 'hr', Administrator 'admin', Technical Admin, Marketing and Business Development 'office'): only says which demo layout to use. The figures are the page's existing HR block
 * (roster week, credentials due, away today) and Branch watch (staff on shift), each read behind its own permission; nothing new is
 * read here.
 */
final class RoleHomeStaff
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
            $actor->hasRole('hr_manager') => 'hr',
            $actor->hasRole('administrator') => 'admin',
            $actor->hasAnyRole(['technical_admin', 'marketing', 'business_development']) => 'office',
            default => null,
        };

        return $layout === null ? null : ['layout' => $layout, 'branchName' => $active->name];
    }
}
