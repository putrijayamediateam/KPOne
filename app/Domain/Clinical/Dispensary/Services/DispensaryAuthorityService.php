<?php

namespace App\Domain\Clinical\Dispensary\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Identity\Models\StaffBranchAssignment;
use App\Domain\Identity\Models\StaffProfile;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class DispensaryAuthorityService
{
    public function __construct(private BranchAccessService $branches) {}

    /** @param array<string,mixed> $attributes */
    public function activeBranch(User $actor, array $attributes): Branch
    {
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);
        if ((int) ($attributes['expected_branch_id'] ?? 0) !== $branch->id) {
            throw ValidationException::withMessages(['expected_branch_id' => 'The active branch changed. Review and retry.']);
        }

        return $branch;
    }

    public function lock(User $actor, Branch $branch, string $permission): User
    {
        $locked = $this->lockAssigned($actor, $branch, $permission);
        if (! $locked->hasAnyRole(['ca', 'ca_supervisor', 'medical_assistant'])) {
            throw new AuthorizationException('You may not access this Dispensary workflow.');
        }

        return $locked;
    }

    /**
     * Like lock(), without the CA role family: the permission and today's branch assignment decide. Used where the owner
     * gave a permission to another role and the caller checks the roles itself (opening stock for the Director, owner 15 Dec 2026).
     */
    public function lockAssigned(User $actor, Branch $branch, string $permission): User
    {
        $locked = User::query()->whereKey($actor->id)->where('organisation_id', $branch->organisation_id)->lockForUpdate()->firstOrFail();
        $locked->load(['roles.permissions', 'permissions']);
        $profile = StaffProfile::query()->where('user_id', $locked->id)->lockForUpdate()->first();
        $assignments = $profile ? StaffBranchAssignment::query()->where('staff_profile_id', $profile->id)->orderBy('id')->lockForUpdate()->get() : collect();
        $date = now()->setTimezone($branch->timezone)->toDateString();
        $assigned = $assignments->contains(fn (StaffBranchAssignment $a): bool => $a->branch_id === $branch->id && $a->valid_from->toDateString() <= $date && ($a->valid_until === null || $a->valid_until->toDateString() >= $date));
        if (! $locked->is_active || ! $profile || ! $locked->can($permission) || ! $assigned) {
            throw new AuthorizationException('You may not access this Dispensary workflow.');
        }

        return $locked;
    }

    /**
     * DSP-23: lock the person who verifies or sends back a case waiting for the doctor's check: a Resident Doctor with
     * dispensary.doctor_check.own, or a CA Supervisor with dispensary.doctor_check.override.branch, assigned to the
     * branch today. The case-level rules (attending doctor, never the preparer) are checked under the case lock.
     */
    public function lockChecker(User $actor, Branch $branch): User
    {
        $locked = User::query()->whereKey($actor->id)->where('organisation_id', $branch->organisation_id)->lockForUpdate()->firstOrFail();
        $locked->load(['roles.permissions', 'permissions']);
        $profile = StaffProfile::query()->where('user_id', $locked->id)->lockForUpdate()->first();
        $assignments = $profile ? StaffBranchAssignment::query()->where('staff_profile_id', $profile->id)->orderBy('id')->lockForUpdate()->get() : collect();
        $date = now()->setTimezone($branch->timezone)->toDateString();
        $assigned = $assignments->contains(fn (StaffBranchAssignment $a): bool => $a->branch_id === $branch->id && $a->valid_from->toDateString() <= $date && ($a->valid_until === null || $a->valid_until->toDateString() >= $date));
        $doctor = $locked->hasRole('resident_doctor') && $locked->can('dispensary.doctor_check.own');
        $supervisor = $locked->hasRole('ca_supervisor') && $locked->can('dispensary.doctor_check.override.branch');
        if (! $locked->is_active || ! $profile || ! ($doctor || $supervisor) || ! $assigned) {
            throw new AuthorizationException('You may not check this Dispensary case.');
        }

        return $locked;
    }
}
