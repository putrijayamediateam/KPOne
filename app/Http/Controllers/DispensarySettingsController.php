<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Dispensary\Labels\DrugLabelLayout;
use App\Domain\Clinical\Dispensary\Services\DispensarySettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** DSP-23 (owner answer 12 = A): the branch's "doctor checks prepared medicine" switch. */
class DispensarySettingsController extends Controller
{
    public function show(Request $request, BranchAccessService $branches, DispensarySettingsService $settings): Response
    {
        $branch = $branches->activeBranch($request->user());
        abort_unless($branch !== null, 404);

        return Inertia::render('Dispensary/Settings', [
            'branch' => ['id' => $branch->id, 'name' => $branch->name],
            'settings' => $settings->current($branch),
            // CL3: the link to the waiting list shows only for someone who may open it (the CA Supervisor).
            'canOpenDoctorChecks' => $request->user()->can('dispensary.doctor_check.override.branch'),
            // Rebuild page 12 (owner, 23 Dec 2026): the prototype's Labels card, read from the label layout itself.
            'labels' => [
                'size' => DrugLabelLayout::DRUG_LABEL_PAGE_SIZE['width'].' × '.DrugLabelLayout::DRUG_LABEL_PAGE_SIZE['height'].' mm',
                'controlledMarker' => DrugLabelLayout::CONTROLLED_MARKER,
            ],
        ]);
    }

    public function update(Request $request, DispensarySettingsService $settings): RedirectResponse
    {
        try {
            $row = $settings->setDoctorCheck($request->user(), $request->only(['expected_branch_id', 'doctor_check_required', 'allergy_question_required', 'lock_version', 'retry_key']));
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('dispensary-settings.show'));
        }
        $message = $request->has('allergy_question_required')
            ? ($row->allergy_question_required ? 'The allergy question is now asked on every case at this branch.' : 'The allergy question is now asked on OTC cases only at this branch.')
            : ($row->doctor_check_required ? 'Doctor\'s check turned on for this branch.' : 'Doctor\'s check turned off for this branch.');
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('dispensary-settings.show');
    }
}
