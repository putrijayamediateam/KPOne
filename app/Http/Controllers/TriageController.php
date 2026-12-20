<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Triage\TriageFormProjection;
use App\Domain\Clinical\Triage\TriageService;
use App\Domain\Queue\Services\QueueRowDetailsService;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitDirectoryService;
use App\Http\Requests\RecordTriageRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** TRI-1b: the Classic triage form. Permission, branch and every rule are checked in the domain; redirects are explicit. */
class TriageController extends Controller
{
    /**
     * CL3 (owner, 29 Nov 2026): the form also shows the patient card from the queue board's details panel (Q-16c). The form
     * authorises first; the panel then checks the same audience (the triage recorders, consultations only, so a read-only
     * form for any other visit gets no card) and records its own read-only open (ids only, never inside a transaction) before
     * any detail is built. A HEAD request gets no card and writes no audit. The triage readings are already on the form.
     */
    public function show(Request $request, Visit $visit, TriageFormProjection $projection, QueueRowDetailsService $details): Response
    {
        $form = $projection->form($request->user(), $visit);
        $patient = null;
        // A fresh copy: the form loads the patient with its name and number only, and the panel needs its own read.
        $fresh = $visit->fresh();
        if ($fresh && $request->isMethod('GET') && $details->canOpen($request->user(), $fresh)) {
            try {
                $patient = $details->open($request->user(), $fresh);
                unset($patient['triage'], $patient['lastBp']);
            } catch (Throwable $e) {
                // The card is shown only once its open is recorded. If that fails, triage itself must still work.
                report($e);
                $patient = null;
            }
        }

        // Clinic operation build (owner, 20 Dec 2026): the form opens as a pop-up over the Registration board.
        return Inertia::render('Triage/Show', [...$form, 'patient' => $patient,
            'board' => Inertia::defer(fn () => app(VisitDirectoryService::class)->backdropBoard($request->user()))]);
    }

    public function store(RecordTriageRequest $request, Visit $visit, TriageService $triage): RedirectResponse
    {
        try {
            $row = $triage->record($request->user(), $visit, $request->validated());
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('visits.triage.show', $visit));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $row->chosen_zone
            ? __('Triage saved · :zone zone', ['zone' => ucfirst($row->chosen_zone)])
            : __('Triage readings saved.')]);

        // Back to the board the pop-up opened over (owner, 20 Dec 2026), not the Triage tab.
        return to_route('registration.index');
    }
}
