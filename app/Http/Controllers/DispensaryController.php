<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Dispensary\Labels\DrugLabelLayout;
use App\Domain\Clinical\Dispensary\Labels\DrugLabelService;
use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Dispensary\Models\DispensaryItem;
use App\Domain\Clinical\Dispensary\Models\DispensaryItemException;
use App\Domain\Clinical\Dispensary\Models\DispensaryServiceLine;
use App\Domain\Clinical\Dispensary\Services\DispensaryDirectoryService;
use App\Domain\Clinical\Dispensary\Services\DispensaryDoctorCheckDirectory;
use App\Domain\Clinical\Dispensary\Services\DispensaryListService;
use App\Domain\Clinical\Dispensary\Services\DispensaryReturnService;
use App\Domain\Clinical\Dispensary\Services\DispensaryService;
use App\Domain\Clinical\Dispensary\Services\OtcDispensaryService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Queue\Display\RoomCallService;
use App\Domain\Queue\Models\BranchRoom;
use App\Domain\Visit\Billing\Services\BillingBuilderService;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitDirectoryService;
use App\Http\Requests\AcknowledgeDispensaryPartialRequest;
use App\Http\Requests\AddDispensaryItemRequest;
use App\Http\Requests\AddDispensaryServiceLineRequest;
use App\Http\Requests\AddOtcAllergyRequest;
use App\Http\Requests\CheckPanelMedicinesRequest;
use App\Http\Requests\ConfirmOtcAllergyRequest;
use App\Http\Requests\DispensaryCaseActionRequest;
use App\Http\Requests\EditDispensaryItemRequest;
use App\Http\Requests\EditDispensaryServiceLineRequest;
use App\Http\Requests\FindDispensaryMedicineBySkuRequest;
use App\Http\Requests\OpenOtcDispensaryRequest;
use App\Http\Requests\RemoveDispensaryItemRequest;
use App\Http\Requests\RemoveDispensaryServiceLineRequest;
use App\Http\Requests\SearchDispensaryMedicinesRequest;
use App\Http\Requests\SearchDispensaryServicesRequest;
use App\Http\Requests\SetDispensaryItemPayerRequest;
use App\Http\Requests\UpdateDispensaryItemRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class DispensaryController extends Controller
{
    public function show(Request $request, DispensaryCase $dispensaryCase, DispensaryDirectoryService $directory, RoomCallService $calls): Response
    {
        $detail = $directory->detail($request->user(), $dispensaryCase);
        $detail['labelLimits'] = DrugLabelLayout::FIELD_BUDGETS;
        // DSP-23: a case waiting for the doctor's check may be printed again (the doctor may ask for a reprint).
        $detail['canPrintLabels'] = $request->user()->can('dispensary.labels.print.branch') && ($dispensaryCase->status === 'completed' || $dispensaryCase->status === DispensaryCase::STATUS_AWAITING_DOCTOR_CHECK || ($dispensaryCase->status === 'dispensing' && $dispensaryCase->current_handler_user_id === $request->user()->id));
        // DSP-26: the Resident Doctor sees the case view only. The label preview opens only for a finished case or one
        // waiting for the doctor's check; the back link returns to the consultation only for its attending clinician.
        $viewOnly = $request->user()->can(DrugLabelService::VIEW_PERMISSION) && ! $request->user()->can('dispensary.view.branch');
        $detail['canPreviewLabels'] = $detail['canPrintLabels'] || ($viewOnly && in_array($dispensaryCase->status, [DispensaryCase::STATUS_COMPLETED, DispensaryCase::STATUS_AWAITING_DOCTOR_CHECK], true));
        if ($detail['canPreviewLabels']) {
            $detail['labelUrl'] = route('dispensary.labels', $dispensaryCase);
        }
        if ($viewOnly) {
            $detail['viewOnly'] = true;
            $detail['backLink'] = $this->viewerBackLink($request, $dispensaryCase);
        }
        if ($detail['status'] !== DispensaryCase::STATUS_COMPLETED && $dispensaryCase->case_type !== DispensaryCase::TYPE_OTC) {
            $detail['tvCall'] = [
                'canCall' => $request->user()->can('dispensary.start.branch')
                    && in_array($detail['status'], [DispensaryCase::STATUS_PENDING, DispensaryCase::STATUS_DISPENSING, DispensaryCase::STATUS_AWAITING_DOCTOR_CHECK], true),
                'rooms' => $calls->rooms(Branch::query()->findOrFail($dispensaryCase->branch_id), BranchRoom::KIND_DISPENSARY),
            ];
        }
        if ($detail['status'] === DispensaryCase::STATUS_COMPLETED && $request->user()->can('billing.view.branch')) {
            $detail['billingUrl'] = route('billing.show', $dispensaryCase->visit);
        }

        if ($detail['status'] === DispensaryCase::STATUS_COMPLETED) {
            // DSP-7: the returns section is its own prop, so the completed-case payload keeps its keys.
            $caseBranch = Branch::query()->findOrFail($dispensaryCase->branch_id);

            return Inertia::render('Dispensary/Completed', [
                'dispensary' => $detail,
                'returns' => app(DispensaryReturnService::class)->panel($request->user(), $dispensaryCase, $caseBranch),
                // DSP-23: a separate prop, so the completed-case payload keeps its keys.
                'supervisorCheck' => app(DispensaryDoctorCheckDirectory::class)->supervisorCheck($dispensaryCase, $caseBranch),
                // CL3: the queue number and how the visit paid, for the header line; a separate prop for the same reason.
                'facts' => collect($directory->caseFacts($request->user(), $dispensaryCase))->only(['queueNumber', 'coverage'])->all(),
            ]);
        }

        // CL3: age, how the visit pays, queue number and the latest TV call, read only and under the same view check.
        $detail['facts'] = $directory->caseFacts($request->user(), $dispensaryCase);

        // Clinic operation build (owner, 20 Dec 2026): dispensing opens as a pop-up over the Registration board.
        return Inertia::render('Dispensary/Show', ['dispensary' => $detail, 'board' => Inertia::defer(fn () => app(VisitDirectoryService::class)->backdropBoard($request->user()))]);
    }

    /**
     * DSP-26 (Daniel): "Back to consultation" only when the page was opened from the consultation and the viewer is
     * that visit's attending clinician; otherwise back to the Registration board.
     *
     * @return array{label: string, href: string}
     */
    private function viewerBackLink(Request $request, DispensaryCase $case): array
    {
        $from = in_array($request->query('from'), ['consultation', 'registration'], true) ? $request->query('from') : 'registration';
        $attending = $case->encounter()->value('attending_clinician_user_id');
        if ($from === 'consultation' && $attending !== null && (int) $attending === $request->user()->id) {
            return ['label' => 'Back to consultation', 'href' => route('encounters.show', $case->visit()->value('visit_number'))];
        }

        return ['label' => 'Back to Registration', 'href' => route('registration.index')];
    }

    public function openOtc(OpenOtcDispensaryRequest $request, Visit $visit, OtcDispensaryService $service): RedirectResponse
    {
        try {
            $case = $service->open($request->user(), $visit, $request->validated());
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('registration.index'));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dispensing started for this OTC visit.']);

        return to_route('dispensary.show', $case);
    }

    public function confirmOtcAllergy(ConfirmOtcAllergyRequest $request, DispensaryCase $dispensaryCase, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->confirmOtcAllergy($request->user(), $dispensaryCase, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Allergy statement recorded.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    public function addOtcAllergy(AddOtcAllergyRequest $request, DispensaryCase $dispensaryCase, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->addOtcAllergy($request->user(), $dispensaryCase, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Allergy added.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    /** DSP-27: the branch's Dispensary list in three status tabs, with counts. Read only. */
    public function index(Request $request, DispensaryListService $list): Response
    {
        return Inertia::render('Dispensary/Index', ['list' => $list->page($request->user(), (string) $request->query('tab', DispensaryListService::TAB_PREPARE), (int) $request->query('page', '1'), (string) $request->query('search', ''), (string) $request->query('type', ''), (string) $request->query('doctor', ''))]);
    }

    /** DSP-7b: returns at the active branch waiting for a check, for the people who may check them. */
    public function returnsToCheck(Request $request, DispensaryReturnService $returns): Response
    {
        $view = $request->query('view', 'waiting');
        $controlled = $request->query('controlled', 'all');

        return Inertia::render('Dispensary/ReturnsToCheck', ['returns' => $returns->waitingList($request->user(), (int) $request->query('page', '1'), is_string($view) ? $view : 'waiting', is_string($controlled) ? $controlled : 'all')]);
    }

    /** DSP-7: record medicine a patient brought back on one line of a completed case. Moves no stock. */
    public function recordReturn(Request $request, DispensaryCase $dispensaryCase, string $itemPublicId, DispensaryReturnService $returns): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $returns->record($request->user(), $dispensaryCase, $itemPublicId, $request->only(['expected_branch_id', 'retry_key', 'expected_return_count', 'quantity', 'reason', 'note', 'condition'])));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Return recorded. It now waits for a check by someone else.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    /** DSP-7: a CA Supervisor who did not record the return checks it: Dispose, Quarantine or Refuse. */
    public function checkReturn(Request $request, DispensaryCase $dispensaryCase, string $returnPublicId, DispensaryReturnService $returns): RedirectResponse
    {
        $check = null;
        $this->stayOnCase($dispensaryCase, function () use (&$check, $request, $dispensaryCase, $returnPublicId, $returns): void {
            $check = $returns->check($request->user(), $dispensaryCase, $returnPublicId, $request->only(['expected_branch_id', 'retry_key', 'outcome', 'refuse_reason', 'refuse_note', 'location_public_id', 'batch_public_id', 'batches']));
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => match ($check?->outcome) {
            'quarantine' => 'Return moved to the returns location.',
            'refuse' => 'Return refused.',
            default => 'Return disposed.',
        }]);

        return to_route('dispensary.show', $dispensaryCase);
    }

    public function labels(Request $request, DispensaryCase $dispensaryCase, DispensaryDirectoryService $directory, ?string $itemPublicId = null): Response
    {
        ['labels' => $labels, 'batchNotes' => $batchNotes, 'reprints' => $reprints] = $directory->labelsWithBatchNotes($request->user(), $dispensaryCase, $itemPublicId);

        // DSP-26: a separate prop, so the label payload keeps its keys; the Resident Doctor previews and never prints.
        return Inertia::render('Dispensary/Labels', ['labels' => $labels, 'labelBatchNotes' => $batchNotes, 'labelReprints' => $reprints, 'labelCanPrint' => $request->user()->can(DrugLabelService::PERMISSION),
            // CL3: screen-only panels under the labels (separate props, so the label payload keeps its keys).
            'labelLimitsSummary' => DrugLabelLayout::limitsSummary(),
            'labelPrintLog' => app(DrugLabelService::class)->printLog($request->user(), $dispensaryCase)]);
    }

    /**
     * DSP-6b: the fresh check before the print dialog, which also logs the print (DSP-6, owner decision 2026-11-05).
     * A POST since DSP-6b, because it writes a print row; the branch, token and blocked-label checks (409) live in
     * DrugLabelService::recordPrint, before anything is written.
     */
    public function printLabels(Request $request, DispensaryCase $dispensaryCase, DispensaryDirectoryService $directory, ?string $itemPublicId = null): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'], 'branch' => ['required', 'integer']]);
        $reprints = $directory->recordLabelPrint($request->user(), $dispensaryCase, $itemPublicId, $request->string('token')->toString(), $request->integer('branch'));

        return response()->json(['current' => true, 'reprints' => $reprints]);
    }

    public function start(DispensaryCaseActionRequest $request, DispensaryCase $dispensaryCase, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->start($request->user(), $dispensaryCase, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dispensing started.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    public function updateItem(UpdateDispensaryItemRequest $request, DispensaryCase $dispensaryCase, DispensaryItem $item, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->updateItem($request->user(), $dispensaryCase, $item, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fulfilment updated.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    public function addItem(AddDispensaryItemRequest $request, DispensaryCase $dispensaryCase, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->addItem($request->user(), $dispensaryCase, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Medicine added to the list.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    public function editItem(EditDispensaryItemRequest $request, DispensaryCase $dispensaryCase, DispensaryItem $item, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->editItem($request->user(), $dispensaryCase, $item, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Medicine saved.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    public function removeItem(RemoveDispensaryItemRequest $request, DispensaryCase $dispensaryCase, DispensaryItem $item, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->removeItem($request->user(), $dispensaryCase, $item, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Medicine removed from the list.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    public function setItemPayer(SetDispensaryItemPayerRequest $request, DispensaryCase $dispensaryCase, DispensaryItem $item, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->setPayer($request->user(), $dispensaryCase, $item, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => $request->validated('payer') === 'panel' ? 'The Panel pays for this medicine now. The change is in the visit log.' : 'The patient pays for this medicine now. The change is in the visit log.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    public function searchMedicines(SearchDispensaryMedicinesRequest $request, DispensaryCase $dispensaryCase, DispensaryDirectoryService $directory): JsonResponse
    {
        return response()->json(['data' => $directory->searchMedicines($request->user(), $dispensaryCase, $request->validated('query'))]);
    }

    /** PNL-MED-3: warnings only; nothing is saved. */
    public function panelMedicineWarnings(CheckPanelMedicinesRequest $request, DispensaryCase $dispensaryCase, DispensaryDirectoryService $directory): JsonResponse
    {
        return response()->json(['data' => $directory->panelMedicineWarnings($request->user(), $dispensaryCase, (array) $request->validated('lines'))]);
    }

    /** DSP-12: the medicine mapped to a scanned SKU, shaped like a search result; nothing is added. */
    public function medicinesForSku(FindDispensaryMedicineBySkuRequest $request, DispensaryCase $dispensaryCase, DispensaryDirectoryService $directory): JsonResponse
    {
        return response()->json(['data' => $directory->medicinesForSku($request->user(), $dispensaryCase, $request->validated('sku'))]);
    }

    public function addService(AddDispensaryServiceLineRequest $request, DispensaryCase $dispensaryCase, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->addServiceLine($request->user(), $dispensaryCase, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Service added to the list.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    public function editService(EditDispensaryServiceLineRequest $request, DispensaryCase $dispensaryCase, DispensaryServiceLine $line, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->editServiceLine($request->user(), $dispensaryCase, $line, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Service saved.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    public function removeService(RemoveDispensaryServiceLineRequest $request, DispensaryCase $dispensaryCase, DispensaryServiceLine $line, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->removeServiceLine($request->user(), $dispensaryCase, $line, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Service removed from the list.']);

        return to_route('dispensary.show', $dispensaryCase);
    }

    public function searchServices(SearchDispensaryServicesRequest $request, DispensaryCase $dispensaryCase, DispensaryDirectoryService $directory): JsonResponse
    {
        return response()->json(['data' => $directory->searchServices($request->user(), $dispensaryCase, $request->validated('query'))]);
    }

    public function returnToDoctor(DispensaryCaseActionRequest $request, DispensaryCase $dispensaryCase, DispensaryService $service): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->returnToDoctor($request->user(), $dispensaryCase, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Case returned to the attending doctor.']);

        return to_route('registration.index');
    }

    public function complete(DispensaryCaseActionRequest $request, DispensaryCase $dispensaryCase, DispensaryService $service, BillingBuilderService $builder): RedirectResponse
    {
        $this->stayOnCase($dispensaryCase, fn () => $service->complete($request->user(), $dispensaryCase, $request->validated()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dispensary completed.']);
        // Clinic operation (owner, 20 Dec 2026, from the prototype): the Billing page opens "Dispense and pay" at once.
        Inertia::flash('dispensePay', true);
        $this->buildBill($request->user(), $dispensaryCase->visit, $builder);

        return $request->user()->can('billing.view.branch') ? to_route('billing.show', $dispensaryCase->visit) : to_route('registration.index');
    }

    /**
     * DSP-PAY-1 (owner, 14 Dec 2026): dispense, then pay on one page. The draft bill is built for the CA once
     * dispensing has committed, through the same service and checks as the Build invoice button. If it cannot be
     * built yet (no permission, services still open, a price missing), the billing page offers Build invoice as before.
     */
    private function buildBill(User $actor, Visit $visit, BillingBuilderService $builder): void
    {
        if (! $actor->can('billing.build.branch')) {
            return;
        }

        try {
            $builder->build($actor, $visit, ['expected_branch_id' => $visit->branch_id]);
        } catch (ValidationException|HttpExceptionInterface) {
            // Left to the Build invoice button, which shows the reason.
        }
    }

    public function acknowledge(AcknowledgeDispensaryPartialRequest $request, DispensaryItemException $exception, DispensaryService $service): RedirectResponse
    {
        $visit = Visit::query()->whereKey(DispensaryCase::query()->whereKey($exception->dispensary_case_id)->where('organisation_id', $request->user()->organisation_id)->value('visit_id'))->firstOrFail();
        try {
            $service->acknowledge($request->user(), $exception, $request->validated());
        } catch (ValidationException $failure) {
            throw $failure->redirectTo(route('encounters.show', $visit));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Partial fulfilment acknowledged.']);

        return to_route('encounters.show', $visit);
    }

    /**
     * NAV-02: a refused action must land back on this Dispensary case, not on whatever
     * full page the session last recorded (the app sends Referrer-Policy: no-referrer).
     */
    private function stayOnCase(DispensaryCase $dispensaryCase, \Closure $action): void
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('dispensary.show', $dispensaryCase));
        }
    }
}
