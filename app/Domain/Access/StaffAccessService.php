<?php

namespace App\Domain\Access;

use App\Domain\Identity\Models\StaffBranchAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class StaffAccessService
{
    /** Owner, 31 Dec 2026: people holding only these roles could merely look at the staff list, so they do not get it. */
    private const NO_DIRECTORY = ['ca', PermissionCatalogue::MEDICAL_ASSISTANT_ROLE, 'resident_doctor', 'marketing', 'business_development'];

    public function __construct(private BranchAccessService $branches) {}

    /** Whether the Staff page opens for this person. Their staff permissions stay: other pages read staff names with them. */
    public function opensDirectory(User $viewer): bool
    {
        return $viewer->roles->pluck('name')->diff(self::NO_DIRECTORY)->isNotEmpty();
    }

    /** @return Builder<User> */
    public function visibleUsers(User $viewer): Builder
    {
        $query = User::query()->where('organisation_id', $viewer->organisation_id);

        if ($viewer->can('staff.view.organisation')) {
            return $query;
        }

        if ($viewer->can('staff.view.branch') && ($branch = $this->branches->activeBranch($viewer))) {
            // The branch's own calendar day, as BranchAccessService::hasEffectiveAssignment() uses (BIL-21).
            $today = now()->setTimezone($branch->timezone)->toDateString();

            return $query->whereHas('staffProfile.branchAssignments', function (Builder $assignment) use ($today, $branch): void {
                /** @var Builder<StaffBranchAssignment> $assignment */
                $assignment->effectiveAt($today)->where('branch_id', $branch->id);
            });
        }

        return $query->whereKey($viewer->id);
    }

    public function canView(User $viewer, User $subject): bool
    {
        if ($viewer->organisation_id !== $subject->organisation_id) {
            return false;
        }

        if ($viewer->is($subject) && $viewer->can('staff.view.own')) {
            return true;
        }

        return $this->visibleUsers($viewer)->whereKey($subject->id)->exists();
    }
}
