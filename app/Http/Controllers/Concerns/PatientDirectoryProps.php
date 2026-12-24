<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Access\BranchAccessService;
use App\Domain\Patient\Models\Patient;
use App\Domain\Patient\Services\PatientDirectoryService;
use App\Domain\Patient\Services\PatientTodayListService;
use App\Domain\Patient\Services\PublicIntakeReviewService;
use App\Domain\Visit\FollowUps\FollowUpService;
use App\Domain\Visit\Services\VisitDirectoryService;
use Illuminate\Http\Request;

/**
 * The Patient directory page props. Also drawn blurred and inert behind the Create patient and Merge requests popups
 * (page review, owner 4 Dec 2026), and only for an account that may open the directory.
 */
trait PatientDirectoryProps
{
    /** @return array<string, mixed>|null */
    protected function patientDirectoryProps(Request $request): ?array
    {
        $actor = $request->user();

        if (! $actor->can('search', Patient::class)) {
            return null;
        }

        return [
            'canCreate' => $actor->can('create', Patient::class),
            'canSeeMergeRequests' => $actor->canAny(['patients.merge.propose.organisation', 'patients.merge.approve.organisation']),
            'today' => app(PatientTodayListService::class)->forActor($actor),
            'recent' => app(PatientDirectoryService::class)->recent($actor),
            'frameCounts' => $this->patientFrameCounts($request),
        ];
    }

    /**
     * Owner, 4 Dec 2026 (page review): the Today and Online Check-in Requests tabs keep their counts on this page, from
     * the same code as the Registration board, and only for those who can open those tabs.
     *
     * @return array{today: int|null, onlineCheckIn: int|null, followUps: int|null}
     */
    protected function patientFrameCounts(Request $request): array
    {
        $actor = $request->user();
        $hasBranch = app(BranchAccessService::class)->activeBranch($actor) !== null;

        return [
            'today' => $hasBranch && $actor->can('visits.view.branch')
                ? app(VisitDirectoryService::class)->search($actor, [])['tabCounts']['all'] : null,
            'onlineCheckIn' => $hasBranch && $actor->can('public_intakes.review.branch')
                ? app(PublicIntakeReviewService::class)->listing($actor)['pendingCount'] : null,
            // Clinic operation (owner, 21 Dec 2026): Follow-ups due, the patients still to contact.
            'followUps' => $hasBranch && $actor->can(FollowUpService::MANAGE_PERMISSION)
                ? app(FollowUpService::class)->board($actor)['counts']['todo'] : null,
        ];
    }
}
