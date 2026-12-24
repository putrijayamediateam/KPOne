<?php

namespace App\Http\Controllers;

use App\Domain\Patient\Models\Patient;
use App\Domain\Patient\Services\PatientAdministrationService;
use App\Domain\Patient\Services\PatientChangeHistoryService;
use App\Domain\Patient\Services\PatientDirectoryService;
use App\Domain\Patient\Services\PatientGuardianService;
use App\Domain\Patient\Services\PatientMergeDirectoryService;
use App\Domain\Patient\Services\PatientMergeLinks;
use App\Domain\Patient\Services\PatientProfileSummaryService;
use App\Domain\Patient\Services\PatientTodayListService;
use App\Domain\Patient\Services\PatientVisitListService;
use App\Domain\Patient\Services\RegistrationSettingsService;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitDirectoryService;
use App\Http\Controllers\Concerns\PatientDirectoryProps;
use App\Http\Controllers\Concerns\PatientProfileProps;
use App\Http\Requests\StorePatientRequest;
use App\Http\Requests\UpdatePatientRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    use PatientDirectoryProps;
    use PatientProfileProps;

    public function index(Request $request): Response
    {
        $this->authorize('search', Patient::class);

        return Inertia::render('Patient/Index', [
            'canCreate' => $request->user()->can('create', Patient::class),
            'canSeeMergeRequests' => $request->user()->canAny(['patients.merge.propose.organisation', 'patients.merge.approve.organisation']),
            'today' => app(PatientTodayListService::class)->forActor($request->user()),
            'recent' => app(PatientDirectoryService::class)->recent($request->user()),
            'frameCounts' => fn () => $this->patientFrameCounts($request),
        ]);
    }

    public function create(Request $request, VisitDirectoryService $directory): Response
    {
        $this->authorize('create', Patient::class);

        return Inertia::render('Patient/Create', [
            'guardianToday' => app(PatientGuardianService::class)->today($request->user()),
            'requirements' => app(RegistrationSettingsService::class)->policy($request->user()->organisation_id),
            // Opened from Register visit: the demo's New patient step, over the same blurred Registration board.
            // Opened from the Patients page: the same popup over the blurred Patient directory.
            'board' => $request->query('then') === 'register'
                ? Inertia::defer(fn () => $directory->backdropBoard($request->user())) : null,
            'directory' => $request->query('then') === 'register'
                ? null : Inertia::defer(fn () => $this->patientDirectoryProps($request)),
        ]);
    }

    public function store(StorePatientRequest $request, PatientAdministrationService $administration): RedirectResponse
    {
        $patient = $administration->create($request->user(), $request->validated(), requireEmergencyContact: true);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Patient record created.')]);

        // Opened from Register visit: go back there with the new patient picked (page review, 4 Dec 2026).
        if ($request->boolean('then_register') && $request->user()->can('create', Visit::class)) {
            return to_route('registration.create', ['patient' => $patient->patient_number]);
        }

        return to_route('patients.show', $patient);
    }

    public function show(Request $request, Patient $patient, PatientDirectoryService $directory, PatientMergeDirectoryService $merges): Response|RedirectResponse
    {
        $this->authorize('view', $patient);
        if ($patient->isMergedAway()) {
            // REG-3: the merged-away record is hidden; its page opens the kept record.
            $kept = PatientMergeLinks::kept($patient);
            Inertia::flash('toast', ['type' => 'info', 'message' => __(':old was merged into :kept.', ['old' => $patient->patient_number, 'kept' => $kept->patient_number])]);

            return to_route('patients.show', $kept);
        }

        return Inertia::render('Patient/Show', [
            'patient' => $directory->detail($request->user(), $patient),
            'merge' => $merges->panel($request->user(), $patient),
            'mergedGuardian' => app(PatientGuardianService::class)->mergedFallback($patient),
            'visits' => app(PatientVisitListService::class)->forPatient($request->user(), $patient),
            // Rebuild page 7 (owner, 22 Dec 2026): the prototype's two panes, the directory list beside the record.
            'summary' => app(PatientProfileSummaryService::class)->forPatient($request->user(), $patient),
            'recent' => $request->user()->can('search', Patient::class) ? $directory->recent($request->user()) : [],
            'canCreate' => $request->user()->can('create', Patient::class),
            'canSeeMergeRequests' => $request->user()->canAny(['patients.merge.propose.organisation', 'patients.merge.approve.organisation']),
            'frameCounts' => fn () => $this->patientFrameCounts($request),
            'history' => $request->user()->can(PatientChangeHistoryService::PERMISSION)
                ? app(PatientChangeHistoryService::class)->page($request->user(), $patient, null, PatientChangeHistoryService::FIRST_PAGE)
                : null,
        ]);
    }

    /** REG-4: older change-history rows for the "Show older changes" button. */
    public function history(Request $request, Patient $patient, PatientChangeHistoryService $history): JsonResponse
    {
        $this->authorize('view', $patient);
        $validated = $request->validate(['cursor' => ['nullable', 'string', 'max:512']]);
        $kept = $patient->isMergedAway() ? PatientMergeLinks::kept($patient) : $patient;

        return response()->json($history->page($request->user(), $kept, $validated['cursor'] ?? null))
            ->header('Cache-Control', 'no-store, private');
    }

    public function edit(Request $request, Patient $patient, PatientDirectoryService $directory): Response|RedirectResponse
    {
        $this->authorize('update', $patient);
        if ($patient->isMergedAway()) {
            return to_route('patients.show', $patient);
        }

        return Inertia::render('Patient/Edit', [
            'requirements' => app(RegistrationSettingsService::class)->policy($request->user()->organisation_id),
            'guardianToday' => app(PatientGuardianService::class)->today($request->user()),
            'patient' => $directory->detail($request->user(), $patient),
            // The profile drawn blurred behind the Edit popup, as in the demo (page review, 4 Dec 2026).
            'profile' => Inertia::defer(fn () => $this->patientProfileBackdropProps($request, $patient->patient_number)),
        ]);
    }

    public function update(UpdatePatientRequest $request, Patient $patient, PatientAdministrationService $administration): RedirectResponse
    {
        $administration->update($patient, $request->validated(), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Patient record updated.')]);

        return to_route('patients.show', $patient);
    }
}
