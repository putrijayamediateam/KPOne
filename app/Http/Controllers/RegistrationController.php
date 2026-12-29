<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Dispensary\Services\DispensaryReturnService;
use App\Domain\Clinical\Triage\TriagePermissions;
use App\Domain\Patient\Models\Patient;
use App\Domain\Patient\Services\PatientGuardianService;
use App\Domain\Patient\Services\PatientVisitListService;
use App\Domain\Patient\Services\PublicIntakeReviewService;
use App\Domain\Patient\Services\RegistrationSettingsService;
use App\Domain\Queue\Readiness\CallHoldPermissions;
use App\Domain\Visit\FollowUps\FollowUpService;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\RegisterAndQueueService;
use App\Domain\Visit\Services\RegistrationBoardStats;
use App\Domain\Visit\Services\VisitDirectoryService;
use App\Http\Controllers\Concerns\PatientProfileProps;
use App\Http\Requests\SearchVisitsRequest;
use App\Http\Requests\StoreVisitRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RegistrationController extends Controller
{
    use PatientProfileProps;

    public function index(
        Request $request,
        VisitDirectoryService $directory,
        PublicIntakeReviewService $reviews,
    ): Response {
        $this->authorize('viewAny', Visit::class);

        // Closures: a partial reload (`only: [...]`, for example the 30-second all-branch counts or a QR history page)
        // then runs only what it asked for, not the whole board query. A full page load evaluates every one of them.
        return Inertia::render('Registration/Index', [
            // TRI-1b: after a triage save the CA comes back to the Triage tab.
            'visits' => fn () => $directory->search($request->user(), $request->query('tab') === 'triage'
                && $request->user()->can(TriagePermissions::RECORD_BRANCH) ? ['board_status' => 'triage'] : []),
            'options' => fn () => $directory->consoleOptions($request->user()),
            'canCreate' => $request->user()->can('create', Visit::class),
            // Owner, 29 Dec 2026: the Returns to check link shows only to a person that page lets in.
            'canCheckReturns' => app(DispensaryReturnService::class)->canCheckReturns($request->user()),
            // Clinic operation rebuild (owner, 21 Dec 2026): the prototype's five tiles above the board.
            'boardStats' => fn () => app(RegistrationBoardStats::class)->for($request->user()),
            // REG-STAGE4: counts for every branch, only for an account that already sees all branches; null otherwise.
            'branchesToday' => fn () => $directory->branchesToday($request->user()),
            // Clinic operation (owner, 21 Dec 2026): the count on the Follow-ups due tab.
            'followUpsDue' => fn () => $request->user()->can(FollowUpService::MANAGE_PERMISSION)
                ? app(FollowUpService::class)->board($request->user())['counts']['todo'] : null,
            'qrIntakes' => fn () => $request->user()->can('public_intakes.review.branch')
                ? $reviews->listing($request->user(), max(1, $request->integer('qr_history_page', 1))) : null,
        ]);
    }

    public function search(SearchVisitsRequest $request, VisitDirectoryService $directory): JsonResponse
    {
        return response()->json($directory->search($request->user(), $request->validated()));
    }

    public function create(Request $request, VisitDirectoryService $directory): Response
    {
        $this->authorize('create', Visit::class);
        // Opened from a Patient profile (?from=patient&patient=KP-…): the popup sits over that profile, not the board.
        $fromPatient = $request->query('from') === 'patient';

        return Inertia::render('Registration/Create', [
            'guardianToday' => app(PatientGuardianService::class)->today($request->user()),
            'options' => $directory->formOptions($request->user()),
            'requirements' => app(RegistrationSettingsService::class)->policy($request->user()->organisation_id),
            'recentPatients' => $directory->recentPatients($request->user()),
            'canMarkNotReady' => $request->user()->can(CallHoldPermissions::SET) && $request->user()->can('queue.enter.branch'),
            'board' => $fromPatient ? null : Inertia::defer(fn () => $directory->backdropBoard($request->user())),
            'profile' => $fromPatient
                ? Inertia::defer(fn () => $this->patientProfileBackdropProps($request, $request->query('patient')))
                : null,
        ]);
    }

    /**
     * AUTO-1: the doctor Auto would pick right now (name only, never why), so the CA's reason field appears only when the
     * doctor chosen by hand is a different one. Read only; the registration itself decides again under lock.
     */
    public function recommendedDoctor(Request $request, VisitDirectoryService $directory): JsonResponse
    {
        $this->authorize('create', Visit::class);
        $request->validate(['patient_number' => ['nullable', 'string', 'max:20']]);

        return response()->json(['doctor' => $directory->recommendedDoctor($request->user(), $request->query('patient_number'))]);
    }

    /** Page review (owner, 7 Dec 2026, layout B): the chosen patient's previous visits at this branch, read only. */
    public function previousVisits(Request $request, PatientVisitListService $visits): JsonResponse
    {
        $this->authorize('create', Visit::class);
        $request->validate(['patient_number' => ['required', 'string', 'max:20']]);
        $actor = $request->user();
        $patient = Patient::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('patient_number', $request->query('patient_number'))
            ->first();

        abort_if(! $patient || $patient->isMergedAway() || ! $actor->can('view', $patient), 404);

        return response()->json($visits->forRegistration($actor, $patient));
    }

    /** Register the Visit and put it on the waiting list in one step, then back to the Registration board. */
    public function store(StoreVisitRequest $request, RegisterAndQueueService $registration): RedirectResponse
    {
        $result = $registration->register($request->user(), $request->validated());
        $visit = $result['visit'];
        Inertia::flash('toast', ['type' => 'success', 'message' => $result['queueLabel']
            ? __('Visit :visit registered · :number is waiting', ['visit' => $visit->visit_number, 'number' => $result['queueLabel']])
            : __('Visit registered.')]);

        // Opened from a Patient profile: back to that profile, where the new visit now shows (page review, 4 Dec 2026).
        if ($result['queueLabel'] && $request->boolean('return_to_patient')) {
            return to_route('patients.show', $visit->patient);
        }

        return $result['queueLabel'] ? to_route('registration.index') : to_route('visits.show', $visit);
    }
}
