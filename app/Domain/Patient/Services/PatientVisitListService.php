<?php

namespace App\Domain\Patient\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Patient\Models\Patient;
use App\Domain\Visit\Models\Visit;
use App\Models\User;

/**
 * CL3: the "Visits" card on the patient page. Read only. A visit belongs to its branch, so the list follows the visit
 * policy exactly: the viewer needs `visits.view.branch` and sees only the visits of their active branch. It carries
 * no money, no reason text and no clinical content. Visits of records merged into this patient are included.
 */
final class PatientVisitListService
{
    public const LIMIT = 10;

    public function __construct(private readonly BranchAccessService $branches) {}

    /** @return list<array{visitNumber: string, registeredAt: string, visitType: string, status: string, coverage: string}>|null */
    public function forPatient(User $actor, Patient $patient): ?array
    {
        $branch = $this->branches->activeBranch($actor);

        if ($branch === null
            || $actor->organisation_id !== $patient->organisation_id
            || ! $actor->can('visits.view.branch')
            || ! $this->branches->canView($actor, $branch)) {
            return null;
        }

        $visits = Visit::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->whereIn('patient_id', PatientMergeLinks::groupIds($patient->id))
            ->orderByDesc('registered_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get(['id', 'visit_number', 'registered_at', 'visit_type', 'status', 'coverage_type'])
            ->map(fn (Visit $visit): array => [
                'visitNumber' => $visit->visit_number,
                'registeredAt' => $visit->registered_at->toIso8601String(),
                'visitType' => $visit->visit_type,
                'status' => $visit->status,
                'coverage' => $visit->coverage_type,
            ])
            ->values()
            ->all();

        return array_values($visits);
    }
}
