<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Models\User;

/**
 * Clean Look Resident doctor home: the demo's "My target" and "My patients right now" cards. Read only, own branch only.
 * The waiting count and rows come from the page's existing `next` block (the doctor's own queue, same source as "Right now" and "Your next
 * things"); the doctor's own target is not read here until the owner decides who sees it, so `target` stays null.
 */
final class RoleHomeDoctor
{
    public function __construct(private BranchAccessService $branches) {}

    /** @return array{branchName: string, target: array{month: string, doneText: string, goalText: string, percent: int}|null}|null */
    public function for(User $actor): ?array
    {
        $active = $this->branches->activeBranch($actor);
        if ($active === null || ! $actor->is_active || ! $actor->hasRole('resident_doctor')) {
            return null;
        }

        return ['branchName' => $active->name, 'target' => null];
    }
}
