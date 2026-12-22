<?php

namespace App\Domain\Patient\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Patient\Models\Patient;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitReasonService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * CL3: the "Visits" card on the patient page. Read only. A visit belongs to its branch, so the list follows the visit
 * policy exactly: the viewer needs `visits.view.branch` and sees only the visits of their active branch. It carries
 * no money, no reason text and no clinical content. Visits of records merged into this patient are included.
 */
final class PatientVisitListService
{
    public const LIMIT = 10;

    public const REGISTRATION_LIMIT = 4;

    public function __construct(
        private readonly BranchAccessService $branches,
        private readonly VisitReasonService $reasons,
    ) {}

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

    /**
     * Page review (owner, 7 Dec 2026, layout B): the chosen patient's previous visits beside the Register visit form.
     * The same rule as the list above (active branch, `visits.view.branch`, merged-in records included); it also
     * carries the reason and the doctor's name, which the Registration board already shows the same viewers at the
     * same branch. No money, no diagnosis and no clinical note. The count leaves cancelled visits out.
     *
     * @return array{count: int, visits: list<array{visitNumber: string, registeredAt: string, visitType: string, status: string, coverage: string, reason: string|null, doctor: string|null}>}|null
     */
    public function forRegistration(User $actor, Patient $patient): ?array
    {
        $branch = $this->branches->activeBranch($actor);

        if ($branch === null
            || $actor->organisation_id !== $patient->organisation_id
            || ! $actor->can('visits.view.branch')
            || ! $this->branches->canView($actor, $branch)) {
            return null;
        }

        $query = Visit::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->whereIn('patient_id', PatientMergeLinks::groupIds($patient->id));

        $visits = (clone $query)
            ->with(['reasonAssignments.reason:id,public_id', 'assignedDoctor:id,name'])
            ->orderByDesc('registered_at')
            ->orderByDesc('id')
            ->limit(self::REGISTRATION_LIMIT)
            ->get(['id', 'visit_number', 'registered_at', 'visit_type', 'status', 'coverage_type', 'visit_reason', 'assigned_doctor_user_id'])
            ->map(fn (Visit $visit): array => [
                'visitNumber' => $visit->visit_number,
                'registeredAt' => $visit->registered_at->toIso8601String(),
                'visitType' => $visit->visit_type,
                'status' => $visit->status,
                'coverage' => $visit->coverage_type,
                'reason' => $this->reasons->summary($visit),
                'doctor' => $visit->assignedDoctor?->name,
            ])
            ->values()
            ->all();

        return [
            'count' => (clone $query)->where('status', '!=', Visit::STATUS_CANCELLED)->count(),
            'visits' => array_values($visits),
        ];
    }

    /**
     * Page review (owner, 6 Dec 2026): the last visit date beside each patient in the Register visit search, under the
     * same rule as the list above (active branch, `visits.view.branch`); merged-in records count, cancelled visits do not,
     * as in the profile. Keyed by the kept patient id; a patient with no visit here is absent.
     *
     * @param  list<int>  $keptIds
     * @return array<int, string>
     */
    public function lastVisitAt(User $actor, array $keptIds): array
    {
        $branch = $this->branches->activeBranch($actor);

        if ($keptIds === [] || $branch === null
            || ! $actor->can('visits.view.branch')
            || ! $this->branches->canView($actor, $branch)) {
            return [];
        }

        return Visit::query()
            ->join('patients', 'patients.id', '=', 'visits.patient_id')
            ->where('visits.organisation_id', $actor->organisation_id)
            ->where('visits.branch_id', $branch->id)
            ->where('visits.status', '!=', Visit::STATUS_CANCELLED)
            ->whereIn(DB::raw('COALESCE(patients.merged_into_patient_id, patients.id)'), $keptIds)
            ->groupBy(DB::raw('COALESCE(patients.merged_into_patient_id, patients.id)'))
            ->selectRaw('COALESCE(patients.merged_into_patient_id, patients.id) AS kept_id, MAX(visits.registered_at) AS last_at')
            ->toBase()
            ->pluck('last_at', 'kept_id')
            ->mapWithKeys(fn (mixed $at, mixed $id): array => [(int) $id => CarbonImmutable::parse((string) $at, 'UTC')->toIso8601String()])
            ->all();
    }

    /**
     * Rebuild page 7 (owner, 22 Dec 2026): the kept ids of the patients last seen at the active branch, newest visit
     * first, with that visit's time. Same rule as {@see self::lastVisitAt()}.
     *
     * @return array<int, string>
     */
    public function recentKeptIds(User $actor, int $limit): array
    {
        $branch = $this->branches->activeBranch($actor);

        if ($branch === null || ! $actor->can('visits.view.branch') || ! $this->branches->canView($actor, $branch)) {
            return [];
        }

        return Visit::query()
            ->join('patients', 'patients.id', '=', 'visits.patient_id')
            ->where('visits.organisation_id', $actor->organisation_id)
            ->where('visits.branch_id', $branch->id)
            ->where('visits.status', '!=', Visit::STATUS_CANCELLED)
            ->groupBy(DB::raw('COALESCE(patients.merged_into_patient_id, patients.id)'))
            ->selectRaw('COALESCE(patients.merged_into_patient_id, patients.id) AS kept_id, MAX(visits.registered_at) AS last_at')
            ->orderByDesc('last_at')
            ->limit($limit)
            ->toBase()
            ->pluck('last_at', 'kept_id')
            ->mapWithKeys(fn (mixed $at, mixed $id): array => [(int) $id => CarbonImmutable::parse((string) $at, 'UTC')->toIso8601String()])
            ->all();
    }
}
