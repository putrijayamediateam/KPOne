<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Models\User;

/**
 * Clean Look Resident doctor home: the demo's "My target" and "My patients right now" cards. Read only, own branch only.
 * Today there is nothing to fill them with (the doctor's own target, sales and waiting rows are a separate read), so both cards
 * come back empty and the screen shows its empty states; the shape below is the contract that read will fill.
 */
final class RoleHomeDoctor
{
    public function __construct(private BranchAccessService $branches) {}

    /** @return array{branchName: string, target: array{month: string, doneText: string, goalText: string, percent: int}|null, waiting: list<array{number: string, name: string, reason: string, minutes: int, zone: string|null}>}|null */
    public function for(User $actor): ?array
    {
        $active = $this->branches->activeBranch($actor);
        if ($active === null || ! $actor->is_active || ! $actor->hasRole('resident_doctor')) {
            return null;
        }

        return ['branchName' => $active->name, 'target' => null, 'waiting' => []];
    }
}
