<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Agents\Consultation\ConsultationHelper;
use App\Domain\Clinical\Dispensary\Services\DoctorDispensaryAttentionService;
use App\Domain\Clinical\Models\ClinicalEncounter;
use App\Domain\Clinical\Models\EncounterDiagnosis;
use App\Domain\Clinical\Models\EncounterVitalObservation;
use App\Domain\Clinical\Packages\PackageSuggestions;
use App\Domain\Clinical\Triage\TriageGuidelineService;
use App\Domain\Clinical\Triage\TriageService;
use App\Domain\Clinical\Triage\TriageViewProjection;
use App\Domain\Clinical\Triage\TriageZoneProjection;
use App\Domain\Patient\Family\FamilyWaitingProjection;
use App\Domain\Patient\Services\PatientMergeLinks;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\QueueNumberFormat;
use App\Domain\Visit\Billing\Services\PanelVisitLimit;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitReasonService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ClinicalEncounterDirectoryService
{
    public function __construct(
        private BranchAccessService $branches,
        private ClinicalSafetyDirectoryService $clinicalSafety,
        private TreatmentPlanDirectoryService $treatmentPlans,
        private DoctorDispensaryAttentionService $dispensaryAttention,
        private VisitReasonService $visitReasons,
        private TriageGuidelineService $triageGuidelines,
        private TriageService $triage,
        private PackageSuggestions $packageSuggestions,
    ) {}

    /** @return array<string, mixed> */
    public function detail(User $actor, Visit $visit): array
    {
        $encounter = ClinicalEncounter::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $visit->branch_id)
            ->where('visit_id', $visit->id)
            ->where('attending_clinician_user_id', $actor->id)
            ->with([
                'visit' => fn ($query) => $query->select([
                    'id', 'organisation_id', 'branch_id', 'patient_id', 'visit_number', 'visit_type',
                    'status', 'priority', 'visit_reason', 'assigned_doctor_user_id', 'registered_at', 'lock_version',
                    'coverage_type', 'panel_id', 'coverage_panel_name_snapshot', 'coverage_panel_note',
                ])->with([
                    'patient:id,organisation_id,patient_number,full_name,date_of_birth,sex',
                    'branch:id,organisation_id,code,name,timezone',
                    'queueEntry:id,organisation_id,branch_id,visit_id,operational_date,queue_number,status,queued_at,called_at,removed_at,removal_reason,lock_version',
                    'reasonAssignments.reason:id,public_id,name',
                ]),
                'attendingClinician:id,organisation_id,name',
                'vitalObservation',
                'diagnoses',
                'holds',
            ])
            ->firstOrFail();
        Gate::forUser($actor)->authorize('view', $encounter);

        $vitals = $encounter->vitalObservation;
        $isActiveConsultation = $encounter->visit->queueEntry?->status === QueueEntry::STATUS_SERVING;
        // Mirrors ConsultationHoldService::assertActiveConsultation() exactly: On Hold
        // and Resume are offered only while the backend would actually allow them, so
        // they never appear on an Awaiting billing or completed consultation.
        $canActOnConsultation = $isActiveConsultation
            && $encounter->visit->status === Visit::STATUS_REGISTERED
            && $encounter->visit->visit_type === 'consultation'
            && $encounter->status === ClinicalEncounter::STATUS_IN_PROGRESS;
        $activeHold = $encounter->holds->first(fn ($hold): bool => $hold->resumed_at === null);
        $heldSeconds = $encounter->holds->sum(fn ($hold): float => $hold->held_at->diffInSeconds(
            $hold->resumed_at ?? now()->utc(),
        ));
        $elapsedSeconds = $encounter->started_at->diffInSeconds(now()->utc());
        $dispensaryCheck = $this->dispensaryAttention->checkForEncounter($actor, $encounter);

        return [
            // FAM-1 part 1: relatives waiting today, with a link to each; never their conditions.
            'familyWaiting' => app(FamilyWaitingProjection::class)->forEncounter($actor, $encounter),
            'branch' => $encounter->visit->branch->only(['id', 'code', 'name', 'timezone']),
            'patient' => [
                'patientNumber' => $encounter->visit->patient->patient_number,
                'name' => $encounter->visit->patient->full_name,
                'dateOfBirth' => $encounter->visit->patient->date_of_birth?->toDateString(),
                'sex' => $encounter->visit->patient->sex,
            ],
            'visit' => [
                'visitNumber' => $encounter->visit->visit_number,
                'priority' => $encounter->visit->priority,
                // TRI-1c: the zone chip for the attending doctor (the page's own viewer) and CA, CA Supervisor; never a reading here.
                'triage' => app(TriageZoneProjection::class)->forVisits($actor, [
                    TriageZoneProjection::subject($encounter->visit, $encounter->visit->queueEntry, $encounter->attending_clinician_user_id),
                ])[$encounter->visit->id] ?? null,
                // TRI-1e: the patient's own doctor reads the whole triage record on its own audited page.
                'triageViewUrl' => app(TriageViewProjection::class)->canView($actor, $encounter->visit)
                    ? route('visits.triage.view', $encounter->visit) : null,
                // Page review 20 (owner, 8 Dec 2026): the visit's current MC, so the Documents tab prints it in one click.
                'currentMedicalCertificate' => $this->currentMedicalCertificate($actor, $encounter->visit),
                'currentReferral' => $this->currentReferral($actor, $encounter->visit),
                'currentAttendance' => $this->currentAttendance($actor, $encounter->visit),
                'isPanel' => $encounter->visit->coverage_type === 'panel',
                'panelNote' => $encounter->visit->coverage_type === 'panel' ? $encounter->visit->coverage_panel_note : null,
                'paymentMethodLabel' => $encounter->visit->coverage_type === 'panel'
                    ? ($encounter->visit->coverage_panel_name_snapshot ?? 'Panel')
                    : 'Self-pay',
                // PNL-26c: one line for the doctor, the Panel total of the orders so far against the Panel's limit per visit; never item prices.
                // PNL-26c: the doctor is told only when the estimate is over the limit; an estimate under it is never sent.
                'panelEstimate' => (function () use ($encounter): ?array {
                    $estimate = app(PanelVisitLimit::class)->estimateForEncounter($encounter->visit, $encounter->id);

                    return $estimate !== null && $estimate['over'] ? $estimate : null;
                })(),
                'registrationReason' => $this->visitReasons->summary($encounter->visit),
                'registrationReasons' => $this->visitReasons->presentation($encounter->visit),
                'registeredAt' => $encounter->visit->registered_at->toIso8601String(),
                'lockVersion' => $encounter->visit->lock_version,
            ],
            'queue' => [
                'queueNumber' => QueueNumberFormat::format($encounter->visit->queueEntry->queue_number),
                'operationalDate' => $encounter->visit->queueEntry->operational_date->toDateString(),
                'status' => $encounter->visit->queueEntry->status,
                'queuedAt' => $encounter->visit->queueEntry->queued_at->toIso8601String(),
                'calledAt' => $encounter->visit->queueEntry->called_at?->toIso8601String(),
                'lockVersion' => $encounter->visit->queueEntry->lock_version,
                // UI hint only; the recall service re-authorizes under lock.
                'canRecall' => $canActOnConsultation && $activeHold === null
                    && ($actor->can('queue.call.own') || $actor->can('queue.call.branch')),
            ],
            'encounter' => [
                'status' => $encounter->status,
                'canChooseDiagnosisPreset' => $canActOnConsultation && $activeHold === null && Gate::forUser($actor)->allows('update', $encounter),
                // Iris slice 2 (owner, 8 Dec 2026): "Ask Iris" only for the attending doctor, while Iris is switched on.
                'canAskIris' => $canActOnConsultation && ConsultationHelper::offeredTo($actor),
                'clinicalNote' => $encounter->clinical_note,
                'startedAt' => $encounter->started_at->toIso8601String(),
                'attendingClinician' => $encounter->attendingClinician->name,
                'lockVersion' => $encounter->lock_version,
                'updatedAt' => $encounter->updated_at->toIso8601String(),
            ],
            'hold' => [
                'isHeld' => $activeHold !== null,
                'startedAt' => $activeHold?->held_at->toIso8601String(),
                'heldMinutes' => (int) floor($heldSeconds / 60),
                'activeMinutes' => (int) floor(max(0, $elapsedSeconds - $heldSeconds) / 60),
                'holdIdempotencyKey' => (string) Str::uuid(),
                'resumeIdempotencyKey' => (string) Str::uuid(),
                'canHold' => $canActOnConsultation && $activeHold === null && $actor->can('consultations.hold.own'),
                'canResume' => $canActOnConsultation && $activeHold !== null && $actor->can('consultations.hold.own'),
            ],
            'vitals' => [
                ...$this->vitals($vitals),
                // TRI-1c: while the vitals are still the copy made at consultation start, who took them at triage and when.
                'fromTriage' => $vitals?->getAttribute('source_triage_assessment_id') !== null && $vitals->observed_at !== null ? [
                    'recordedBy' => User::query()->whereKey($vitals->getAttribute('recorded_by_user_id'))->value('name'),
                    'recordedAt' => $vitals->observed_at->setTimezone($encounter->visit->branch->timezone)->format('j M Y, g:i A'),
                ] : null,
            ],
            // Q-12: the red limits of the triage guideline in force and the patient's age band (never the signs), for the "Check" line on
            // vitals read from the note. Null when no guideline is in force. Reference limits only; the doctor already sees the date of birth.
            'vitalLimits' => $this->vitalLimits($actor, $encounter),
            // PKG-3 (owner, 14 Dec 2026): soft package suggestions for the attending doctor, rules only. Empty when none match.
            'packageSuggestions' => $this->packageSuggestions->forEncounter($actor, $encounter, $canActOnConsultation, $this->vitals($vitals)['bmi']),
            'diagnoses' => $encounter->diagnoses->map(fn (EncounterDiagnosis $diagnosis): array => [
                'diagnosisText' => $diagnosis->diagnosis_text,
                'diagnosisCode' => $diagnosis->diagnosis_code,
                'codeSystem' => $diagnosis->code_system,
                'isPrimary' => $diagnosis->is_primary,
            ])->values(),
            // DSP-30: while the doctor's check of prepared medicine is waiting, the allergy list shows read only.
            'allergies' => $isActiveConsultation
                ? $this->clinicalSafety->allergies($actor, $encounter)
                : ($dispensaryCheck !== null ? $this->clinicalSafety->allergiesDuringDoctorCheck($actor, $encounter) : null),
            'problems' => $isActiveConsultation ? $this->clinicalSafety->problems($actor, $encounter) : null,
            'treatmentPlan' => $this->treatmentPlans->detail($actor, $encounter),
            'dispensaryAttention' => $this->dispensaryAttention->forEncounter($actor, $encounter),
            'dispensaryCheck' => $dispensaryCheck,
            'dispensaryCheckedInstead' => $this->dispensaryAttention->supervisorCheckForEncounter($actor, $encounter),
            'history' => $this->history($actor, $encounter),
        ];
    }

    /** @return array<string, mixed> */
    public function historicalDetail(User $actor, Visit $historicalVisit): array
    {
        $historical = ClinicalEncounter::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('visit_id', $historicalVisit->id)
            ->with([
                'visit' => fn ($query) => $query->select([
                    'id', 'organisation_id', 'branch_id', 'patient_id', 'visit_number',
                ])->with('patient:id,organisation_id,patient_number,full_name,date_of_birth,sex'),
                'branch:id,organisation_id,code,name,timezone',
                'attendingClinician:id,organisation_id,name',
                'vitalObservation',
                'diagnoses',
            ])
            ->firstOrFail();

        $currentCare = $this->currentCareEncounter($actor, $historical->visit->patient_id);
        abort_unless(
            Gate::forUser($actor)->allows('viewHistory', [$historical, $currentCare]),
            404,
        );

        return [
            'patient' => [
                'patientNumber' => $historical->visit->patient->patient_number,
                'name' => $historical->visit->patient->full_name,
                'dateOfBirth' => $historical->visit->patient->date_of_birth?->toDateString(),
                'sex' => $historical->visit->patient->sex,
            ],
            'visit' => [
                'visitNumber' => $historical->visit->visit_number,
            ],
            'branch' => [
                'name' => $historical->branch->name,
                'timezone' => $historical->branch->timezone,
            ],
            'encounter' => [
                'status' => $historical->status,
                'clinicalNote' => $historical->clinical_note,
                'startedAt' => $historical->started_at->toIso8601String(),
                'attendingClinician' => $historical->attendingClinician->name,
            ],
            'vitals' => $this->vitals($historical->vitalObservation),
            'diagnoses' => $historical->diagnoses->map(fn (EncounterDiagnosis $diagnosis): array => [
                'diagnosisText' => $diagnosis->diagnosis_text,
                'diagnosisCode' => $diagnosis->diagnosis_code,
                'codeSystem' => $diagnosis->code_system,
                'isPrimary' => $diagnosis->is_primary,
            ])->values(),
            'navigation' => [
                'backLabel' => $currentCare ? 'Current consultation' : 'My queue',
                'backUrl' => $currentCare
                    ? route('encounters.show', $currentCare->visit)
                    : route('queue.index'),
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function history(User $actor, ClinicalEncounter $current): array
    {
        if (Gate::forUser($actor)->denies('history', $current)
            || $current->status !== ClinicalEncounter::STATUS_IN_PROGRESS
            || $current->visit->assigned_doctor_user_id !== $actor->id
            || $current->visit->status !== Visit::STATUS_REGISTERED
            || $current->visit->visit_type !== 'consultation'
            || $current->visit->queueEntry?->status !== QueueEntry::STATUS_SERVING) {
            return [];
        }

        $history = ClinicalEncounter::query()
            ->where('clinical_encounters.organisation_id', $current->organisation_id)
            ->whereKeyNot($current->id)
            // REG-3: history also lists visits of records merged into this patient (read only).
            ->whereHas('visit', fn ($query) => $query
                ->whereIn('patient_id', PatientMergeLinks::groupIds($current->visit->patient_id)))
            ->with([
                'visit' => fn ($query) => $query->select([
                    'id', 'organisation_id', 'branch_id', 'visit_number', 'patient_id', 'visit_reason', 'status',
                ])->with('reasonAssignments.reason:id,public_id,name'),
                'branch:id,organisation_id,code,name',
                'attendingClinician:id,organisation_id,name',
                // CL3 (owner decision 29 Nov, "Ya, tanpa audit tambahan"): the past-visits card shows each earlier
                // consultation's primary diagnosis and blood pressure. Nothing else clinical is added to this list.
                'diagnoses',
                'vitalObservation',
            ])
            ->latest('started_at')
            ->limit(15)
            ->get([
                'id', 'organisation_id', 'branch_id', 'visit_id', 'attending_clinician_user_id',
                'status', 'started_at',
            ])
            ->map(fn (ClinicalEncounter $encounter): array => [
                'startedAt' => $encounter->started_at->toIso8601String(),
                'branch' => $encounter->branch->name,
                'attendingClinician' => $encounter->attendingClinician->name,
                'status' => $encounter->status,
                'visitReason' => $this->visitReasons->summary($encounter->visit),
                'primaryDiagnosis' => ($encounter->diagnoses->firstWhere('is_primary', true) ?? $encounter->diagnoses->first())?->diagnosis_text,
                'bloodPressure' => $encounter->vitalObservation?->systolic_bp !== null && $encounter->vitalObservation->diastolic_bp !== null
                    ? ['systolic' => $encounter->vitalObservation->systolic_bp, 'diastolic' => $encounter->vitalObservation->diastolic_bp]
                    : null,
                'viewUrl' => route('encounters.history.show', $encounter->visit),
                // DS-01c: the full page for a completed visit of this branch is the Invoices page (ordered vs dispensed, payment).
                'invoiceUrl' => $encounter->visit->status === Visit::STATUS_COMPLETED && $encounter->visit->branch_id === $current->branch_id && $actor->can('visits.history.view.branch')
                    ? route('visits.history', ['visit' => $encounter->visit, 'from_visit' => $current->visit->visit_number])
                    : null,
            ])->values()->all();

        return array_values($history);
    }

    private function currentCareEncounter(User $actor, int $patientId): ?ClinicalEncounter
    {
        if (! $actor->is_active
            || ! $actor->hasRole('resident_doctor')
            || ! $actor->can('encounters.view.own')
            || ! $actor->can('encounters.history.view.organisation')
            || ! $actor->staffProfile()->exists()) {
            return null;
        }

        $activeBranch = $this->branches->activeBranch($actor);
        if (! $activeBranch
            || ! $this->branches->canSelect($actor, $activeBranch)
            || ! $this->branches->hasEffectiveAssignment($actor, $activeBranch)) {
            return null;
        }

        return ClinicalEncounter::query()
            ->where('clinical_encounters.organisation_id', $actor->organisation_id)
            ->where('clinical_encounters.branch_id', $activeBranch->id)
            ->where('clinical_encounters.attending_clinician_user_id', $actor->id)
            ->where('clinical_encounters.status', ClinicalEncounter::STATUS_IN_PROGRESS)
            ->whereHas('visit', fn ($query) => $query
                ->where('patient_id', $patientId)
                ->where('assigned_doctor_user_id', $actor->id)
                ->where('status', Visit::STATUS_REGISTERED)
                ->where('visit_type', 'consultation')
                ->whereHas('queueEntry', fn ($queue) => $queue->where('status', QueueEntry::STATUS_SERVING)))
            ->with([
                'visit' => fn ($query) => $query->select([
                    'id', 'organisation_id', 'branch_id', 'patient_id', 'visit_number',
                    'visit_type', 'status', 'assigned_doctor_user_id',
                ])->with('queueEntry:id,organisation_id,branch_id,visit_id,status'),
            ])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array{versionNumber: int, ageBand: string, limits: list<array{reading: string, age_band: string, direction: string, limit_value: string, zone: string}>}|null
     */
    private function vitalLimits(User $actor, ClinicalEncounter $encounter): ?array
    {
        // The caller already proved this is the actor's own consultation (the encounter lookup and the view gate); the limits are
        // organisation reference data with no patient content, so no further permission is needed (owner decision 21 Nov 2026).
        $guideline = $this->triageGuidelines->inForce($actor->organisation_id);

        if ($guideline === null) {
            return null;
        }

        return [
            'versionNumber' => $guideline->version_number,
            'ageBand' => $this->triage->ageBand($encounter->visit, $encounter->visit->branch->timezone, $guideline->child_age_limit_years),
            'limits' => array_values(array_filter(
                TriageService::limits($guideline),
                fn (array $limit): bool => $limit['zone'] === 'red',
            )),
        ];
    }

    /** @return array<string, mixed> */
    private function vitals(?EncounterVitalObservation $vitals): array
    {
        $weight = $vitals?->weight_kg !== null ? (float) $vitals->weight_kg : null;
        $height = $vitals?->height_cm !== null ? (float) $vitals->height_cm : null;
        $bmi = $weight !== null && $height !== null && $height > 0
            ? round($weight / (($height / 100) ** 2), 1)
            : null;

        return [
            'observedAt' => $vitals?->observed_at?->toIso8601String(),
            'systolicBp' => $vitals?->systolic_bp,
            'diastolicBp' => $vitals?->diastolic_bp,
            'pulseBpm' => $vitals?->pulse_bpm,
            'temperatureCelsius' => $vitals?->temperature_celsius,
            'spo2Percent' => $vitals?->spo2_percent,
            'weightKg' => $vitals?->weight_kg,
            'heightCm' => $vitals?->height_cm,
            'bmi' => $bmi,
        ];
    }

    /**
     * The newest MC on the visit that was neither replaced nor voided, only for a viewer who may open and print it
     * (the MC page itself still checks the branch and the visit on every open).
     *
     * @return array{id: int, number: string}|null
     */
    private function currentMedicalCertificate(User $actor, Visit $visit): ?array
    {
        $permissions = $actor->getAllPermissions()->pluck('name');

        if (! $permissions->contains('medical_certificates.print.branch')
            || ! $permissions->contains(fn (string $name): bool => in_array($name, ['medical_certificates.view.own', 'medical_certificates.view.branch'], true))) {
            return null;
        }

        return $this->currentDocument('medical_certificates', 'mc_actions', $visit, null);
    }

    /**
     * The visit's current referral letter, only for its issuing doctor holding referrals.view.own and referrals.print.own,
     * the same rule ReferralService::copy() applies when the letter opens.
     *
     * @return array{id: int, number: string}|null
     */
    private function currentReferral(User $actor, Visit $visit): ?array
    {
        $permissions = $actor->getAllPermissions()->pluck('name');

        if (! $permissions->contains('referrals.view.own') || ! $permissions->contains('referrals.print.own')) {
            return null;
        }

        return $this->currentDocument('referral_documents', 'referral_actions', $visit, $actor->id);
    }

    /**
     * The visit's current attendance confirmation, by the scope AttendanceAuthority::lockRead() uses when it prints: branch
     * view and print see any issuer's copy, own view and print only the viewer's own.
     *
     * @return array{id: int, number: string}|null
     */
    private function currentAttendance(User $actor, Visit $visit): ?array
    {
        $permissions = $actor->getAllPermissions()->pluck('name');
        $scope = $permissions->contains('attendance_documents.view.branch') ? 'branch' : 'own';

        if (! $permissions->contains('attendance_documents.view.'.$scope) || ! $permissions->contains('attendance_documents.print.'.$scope)) {
            return null;
        }

        return $this->currentDocument('attendance_documents', 'attendance_actions', $visit, $scope === 'own' ? $actor->id : null);
    }

    /**
     * The newest document of the visit that no replace or void action points at.
     *
     * @return array{id: int, number: string}|null
     */
    private function currentDocument(string $table, string $actions, Visit $visit, ?int $issuerId): ?array
    {
        $document = DB::table($table)
            ->where('visit_id', $visit->id)
            ->where('branch_id', $visit->branch_id)
            ->when($issuerId !== null, fn ($query) => $query->where('issuer_user_id', $issuerId))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from($actions)->whereColumn($actions.'.replaces_id', $table.'.id'))
            ->orderByDesc('id')
            ->first(['id', 'number']);

        return $document === null ? null : ['id' => (int) $document->id, 'number' => (string) $document->number];
    }
}
