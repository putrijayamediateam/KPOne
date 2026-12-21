<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Documents\AttendanceService;
use App\Domain\Clinical\Documents\MedicalCertificateDirectory;
use App\Domain\Clinical\Documents\ReferralService;
use App\Domain\Clinical\Services\ClinicalEncounterDirectoryService;
use App\Domain\Clinical\Services\ClinicalEncounterService;
use App\Domain\Clinical\Services\EncounterDiagnosisPresetDirectoryService;
use App\Domain\Clinical\Services\FrequentDiagnoses;
use App\Domain\Queue\Display\RoomCallService;
use App\Domain\Queue\Models\BranchRoom;
use App\Domain\Queue\Treatment\TreatmentStepProjection;
use App\Domain\Queue\Treatment\TreatmentStepService;
use App\Domain\Visit\Billing\Review\BillingReviewService;
use App\Domain\Visit\FollowUps\FollowUpService;
use App\Domain\Visit\Models\Visit;
use App\Http\Requests\StartClinicalEncounterRequest;
use App\Http\Requests\UpdateClinicalEncounterRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClinicalEncounterController extends Controller
{
    public function store(
        StartClinicalEncounterRequest $request,
        Visit $visit,
        ClinicalEncounterService $encounters,
    ): RedirectResponse {
        $encounters->start($request->user(), $visit, $request->validated());

        return to_route('encounters.show', $visit);
    }

    public function show(
        Request $request,
        Visit $visit,
        ClinicalEncounterDirectoryService $directory,
        RoomCallService $calls,
        TreatmentStepService $treatment,
        TreatmentStepProjection $treatmentProjection,
        BillingReviewService $billReview,
    ): Response {
        // detail() authorises the encounter view first; only then may the attending doctor's open acknowledge Q-2.
        $clinical = $directory->detail($request->user(), $visit);
        try {
            $treatment->acknowledgeOnOpen($request->user(), $visit);
        } catch (\Throwable $exception) {
            // The acknowledgement is a convenience; a failure (for example the audit) never blocks the page.
            report($exception);
        }
        $entry = $visit->queueEntry()->first();
        $entry?->setRelation('visit', $visit->refresh());

        return Inertia::render('Clinical/Show', [
            'clinical' => $clinical,
            // Clinic operation (owner, 21 Dec 2026): the doctor's "come back in…" for this visit.
            'followUp' => app(FollowUpService::class)->forEncounter($visit),
            'treatmentRooms' => $calls->rooms($visit->branch, BranchRoom::KIND_TREATMENT),
            // Clinic operation (owner, 21 Dec 2026, Diagnosis design A): one-tap chips of the doctor's own most-used diagnoses.
            'frequentDiagnoses' => app(FrequentDiagnoses::class)->forDoctor($request->user()),
            'treatmentProgress' => $entry ? ($treatmentProjection->rows($request->user(), [$entry])[$entry->id] ?? null) : null,
            // BIL-37: the doctor's read-only bill of this visit, once a non-draft invoice exists.
            'billViewUrl' => $request->user()->can(BillingReviewService::PERMISSION) && $billReview->canOpen($request->user(), $visit) && $billReview->hasBill($visit)
                ? route('billing.review', $visit) : null,
            // Page review 20 (owner, 8 Dec 2026, build A): the Documents tab issues MCs and letters in place. Each history
            // loads only when the tab asks for it, through the same service, permission and audit as its own page.
            'certificates' => Inertia::optional(fn () => $request->user()->canAny(['medical_certificates.view.own', 'medical_certificates.view.branch'])
                ? app(MedicalCertificateDirectory::class)->history($request->user(), $visit) : null),
            'referrals' => Inertia::optional(fn () => $request->user()->can('referrals.view.own') ? app(ReferralService::class)->history($request->user(), $visit, 1) : null),
            'attendance' => Inertia::optional(fn () => $request->user()->can('attendance_documents.view.own') ? app(AttendanceService::class)->history($request->user(), $visit, 1) : null),
        ]);
    }

    public function history(
        Request $request,
        Visit $historicalVisit,
        ClinicalEncounterDirectoryService $directory,
    ): Response|JsonResponse {
        $historical = $directory->historicalDetail($request->user(), $historicalVisit);

        if ($request->expectsJson()) {
            return response()->json($historical);
        }

        return Inertia::render('Clinical/HistoryShow', ['historical' => $historical]);
    }

    public function diagnosisPresets(Request $request, Visit $visit, EncounterDiagnosisPresetDirectoryService $directory): JsonResponse
    {
        $data = $request->validate(['expected_branch_id' => ['required', 'integer', 'min:1'], 'q' => ['sometimes', 'nullable', 'string', 'max:200']]);

        return response()->json(['data' => $directory->search($request->user(), $visit, (int) $data['expected_branch_id'], trim((string) ($data['q'] ?? '')))]);
    }

    public function update(
        UpdateClinicalEncounterRequest $request,
        Visit $visit,
        ClinicalEncounterService $encounters,
    ): RedirectResponse {
        $encounters->update($request->user(), $visit, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Clinical record saved.')]);

        return to_route('encounters.show', $visit);
    }
}
