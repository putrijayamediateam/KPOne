<?php

namespace App\Domain\Queue\Display;

use App\Domain\Access\StaffAccessService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Queue\Models\BranchDisplaySetting;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * CL3-QUEUE: who last saved a branch's TV settings and when, for the TV settings page. Read only.
 *
 * The person is named under the same staff-directory visibility rule the owner approved for Billing (BIL-2): the name only if
 * the viewer may already see that person in the staff directory, otherwise "Staff member"; the viewer's own save reads "You".
 * The time is shown in the branch's own time zone. This never reaches the TV feed.
 */
final class QueueDisplaySavedService
{
    public function __construct(private StaffAccessService $staff) {}

    /** @return array{savedAt: ?string, savedBy: ?string} */
    public function forBranch(User $viewer, Branch $branch): array
    {
        $settings = BranchDisplaySetting::query()
            ->where('organisation_id', $viewer->organisation_id)
            ->where('branch_id', $branch->id)
            ->first(['updated_at', 'updated_by_user_id']);

        if ($settings === null) {
            return ['savedAt' => null, 'savedBy' => null];
        }

        $by = (int) $settings->updated_by_user_id;
        $name = $by === $viewer->id
            ? 'You'
            : ($this->staff->visibleUsers($viewer)->whereKey($by)->value('name') ?? 'Staff member');

        return [
            'savedAt' => $settings->updated_at === null
                ? null
                : Carbon::parse($settings->updated_at)->setTimezone($branch->timezone)->format('j M Y, g:i A'),
            'savedBy' => (string) $name,
        ];
    }
}
