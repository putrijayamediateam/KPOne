<?php

namespace App\Http\Controllers;

use App\Domain\Visit\FollowUps\FollowUpService;
use App\Domain\Visit\FollowUps\VisitFollowUp;
use App\Domain\Visit\Models\Visit;
use App\Http\Controllers\Concerns\PatientDirectoryProps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Clinic operation (owner, 21 Dec 2026): Follow-ups due under Front desk, and the doctor's "come back in…". */
class FollowUpController extends Controller
{
    use PatientDirectoryProps;

    public function index(Request $request, FollowUpService $followUps): Response
    {
        return Inertia::render('FollowUps/Index', [
            'followUps' => $followUps->board($request->user()),
            'frameCounts' => fn () => $this->patientFrameCounts($request),
            'canRegister' => $request->user()->can('create', Visit::class),
        ]);
    }

    public function details(Request $request, VisitFollowUp $followUp, FollowUpService $followUps): JsonResponse
    {
        return response()->json($followUps->detail($request->user(), $followUp));
    }

    public function status(Request $request, VisitFollowUp $followUp, FollowUpService $followUps): RedirectResponse
    {
        $result = $followUps->mark($request->user(), $followUp, $request->only(['action', 'lock_version', 'expected_branch_id']));
        Inertia::flash('toast', ['type' => 'success', 'message' => match ($result->status) {
            VisitFollowUp::STATUS_CONTACTED => 'Marked as contacted. The patient moves to Came once their visit is registered.',
            VisitFollowUp::STATUS_NO_SHOW => 'Marked as didn\'t come.',
            default => 'Back in To contact.',
        }]);

        return redirect()->route('follow-ups.index');
    }

    public function set(Request $request, Visit $visit, FollowUpService $followUps): RedirectResponse
    {
        $result = $followUps->set($request->user(), $visit, $request->only(['days', 'lock_version', 'expected_branch_id']));
        Inertia::flash('toast', ['type' => 'success', 'message' => $result
            ? "Follow-up set for {$result->due_on->format('j M')}. The front desk sees it on Follow-ups due."
            : 'No follow-up for this visit.']);

        return redirect()->route('encounters.show', $visit);
    }
}
