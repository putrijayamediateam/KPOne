<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Dispensary\Services\DispensaryDirectoryService;
use App\Domain\Organisation\BusinessDetails\BranchLetterheadService;
use App\Domain\Organisation\BusinessDetails\BusinessDetailAsset;
use App\Domain\Visit\Billing\Models\Invoice;
use App\Domain\Visit\Billing\Models\IssuedBillingDocumentPrint;
use App\Domain\Visit\Billing\Models\Payment;
use App\Domain\Visit\Billing\Services\BillingBuilderService;
use App\Domain\Visit\Billing\Services\BillingDirectoryService;
use App\Domain\Visit\Billing\Services\CompleteVisitationService;
use App\Domain\Visit\Billing\Services\DispensingPanelShare;
use App\Domain\Visit\Billing\Services\FamilyBillExclusionService;
use App\Domain\Visit\Billing\Services\FamilyBillPaymentService;
use App\Domain\Visit\Billing\Services\FamilyBillService;
use App\Domain\Visit\Billing\Services\InvoiceAdjustmentService;
use App\Domain\Visit\Billing\Services\InvoiceCorrectionService;
use App\Domain\Visit\Billing\Services\IssuedBillingDocumentService;
use App\Domain\Visit\Billing\Services\OutstandingBillService;
use App\Domain\Visit\Billing\Services\PaymentService;
use App\Domain\Visit\Billing\Services\ReceiptCorrectionService;
use App\Domain\Visit\Billing\Services\RefundService;
use App\Domain\Visit\Billing\Services\ResponsibilityService;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitDirectoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BillingController extends Controller
{
    public function show(Request $request, Visit $visit, BillingDirectoryService $directory): Response
    {
        return Inertia::render('Billing/Show', ['billing' => $directory->detail($request->user(), $visit) + [
            'waitingToPay' => $directory->waitingToPay($request->user(), $visit),
            'payFacts' => app(DispensaryDirectoryService::class)->billingFacts($request->user(), $visit),
        ], 'board' => Inertia::defer(fn () => app(VisitDirectoryService::class)->backdropBoard($request->user())), ]);
    }

    public function outstanding(Request $request, Visit $visit, string $group, OutstandingBillService $service): JsonResponse
    {
        $input = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);

        return response()->json($service->page($request->user(), $visit, $group, (int) ($input['page'] ?? 1)));
    }

    public function payments(Request $request, Visit $visit, BillingDirectoryService $directory): Response
    {
        // Billing page 5 (owner pick A, 24 Dec 2026): the old Payments address opens the same one bill pop-up.
        return Inertia::render('Billing/Payments', ['billing' => $directory->detail($request->user(), $visit) + [
            'waitingToPay' => $directory->waitingToPay($request->user(), $visit),
            'payFacts' => app(DispensaryDirectoryService::class)->billingFacts($request->user(), $visit),
        ], 'board' => Inertia::defer(fn () => app(VisitDirectoryService::class)->backdropBoard($request->user())), ]);
    }

    public function family(Request $request, Visit $visit, FamilyBillService $service): Response
    {
        $family = $service->view($request->user(), $visit);
        abort_if($family === null, 404);

        return Inertia::render('Billing/Family', ['family' => $family]);
    }

    public function familyPayment(Request $request, Visit $visit, FamilyBillPaymentService $service): RedirectResponse
    {
        $this->stayOnFamilyBill($visit, fn () => $service->pay($request->user(), $visit, $request->only(['expected_branch_id', 'idempotency_key', 'method', 'reference', 'amount_sen', 'expected_total_sen', 'members'])));

        return to_route('billing.family', $visit)->with('success', 'Family payment recorded. Each person has their own receipt.');
    }

    public function familyRemove(Request $request, Visit $visit, FamilyBillExclusionService $service): RedirectResponse
    {
        $this->stayOnFamilyBill($visit, fn () => $service->remove($request->user(), $visit, $request->only(['expected_branch_id', 'invoice_public_id'])));

        return to_route('billing.family', $visit);
    }

    public function familyRestore(Request $request, Visit $visit, FamilyBillExclusionService $service): RedirectResponse
    {
        $this->stayOnFamilyBill($visit, fn () => $service->restore($request->user(), $visit, $request->only(['expected_branch_id', 'invoice_public_id'])));

        return to_route('billing.family', $visit);
    }

    public function build(Request $request, Visit $visit, BillingBuilderService $service): RedirectResponse
    {
        $this->stayOnBilling($visit, fn () => $service->build($request->user(), $visit, $request->only(['expected_branch_id', 'lock_version'])));

        return to_route('billing.show', $visit);
    }

    public function finalize(Request $request, Visit $visit, Invoice $invoice, BillingBuilderService $service, DispensingPanelShare $panelShare): RedirectResponse
    {
        $this->stayOnBilling($visit, fn () => $service->finalize($request->user(), $visit, $invoice, $request->only(['expected_branch_id', 'lock_version'])));
        $panelShare->proposeAfterFinalize($request->user(), $visit, $invoice);

        return to_route('billing.show', $visit);
    }

    public function payment(Request $request, Visit $visit, Invoice $invoice, PaymentService $service): RedirectResponse
    {
        $this->stayOnSettlement($request, $visit, fn () => $service->add($request->user(), $visit, $invoice, $request->only(['expected_branch_id', 'lock_version', 'amount_sen', 'method', 'reference', 'idempotency_key'])));

        return redirect($this->settlementDestination($request, $visit));
    }

    public function propose(Request $request, Visit $visit, Invoice $invoice, string $kind, ResponsibilityService $service): RedirectResponse
    {
        $this->stayOnSettlement($request, $visit, fn () => $service->propose($request->user(), $visit, $invoice, $kind, $request->only(['expected_branch_id', 'lock_version', 'amount_sen', 'reason', 'due_date', 'panel_id', 'member_reference'])));

        return redirect($this->settlementDestination($request, $visit));
    }

    public function approve(Request $request, Visit $visit, Invoice $invoice, string $kind, string $proposal, ResponsibilityService $service): RedirectResponse
    {
        $this->stayOnSettlement($request, $visit, fn () => $service->approve($request->user(), $visit, $invoice, $kind, $proposal, $request->only(['expected_branch_id', 'lock_version', 'proposal_lock_version'])));

        return redirect($this->settlementDestination($request, $visit));
    }

    public function reverse(Request $request, Visit $visit, Invoice $invoice, Payment $payment, InvoiceCorrectionService $service): RedirectResponse
    {
        $this->stayOnSettlement($request, $visit, fn () => $service->reverse($request->user(), $visit, $invoice, $payment, $request->only(['expected_branch_id', 'lock_version', 'payment_lock_version', 'reason', 'recording_error_only'])));

        return redirect($this->settlementDestination($request, $visit));
    }

    /** BIL-16: correct a receipt recorded in error on a completed visit (reverse it and record what was received). */
    public function correctReceipt(Request $request, Visit $visit, Invoice $invoice, Payment $payment, ReceiptCorrectionService $service): RedirectResponse
    {
        $this->stayOnSettlement($request, $visit, fn () => $service->correct($request->user(), $visit, $invoice, $payment, $request->only(['expected_branch_id', 'lock_version',
            'payment_lock_version', 'reason', 'recording_error_only', 'received_sen', 'method', 'reference', 'idempotency_key'])));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Receipt corrected.']);

        return redirect($this->settlementDestination($request, $visit));
    }

    /** BIL-6: record money handed back for a reversed receipt (approved later by someone else). */
    public function refund(Request $request, Visit $visit, string $payment, RefundService $service): RedirectResponse
    {
        $this->stayOnSettlement($request, $visit, fn () => $service->record($request->user(), $visit, $payment, $request->only(['expected_branch_id', 'payment_method_id', 'reason_code', 'amount_sen', 'idempotency_key'])));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Refund recorded. Someone else must now approve it.']);

        return redirect($this->settlementDestination($request, $visit));
    }

    /** BIL-32 (owner Q5 = A): reverse and refund a receipt of a locked day together. */
    public function refundWithReversal(Request $request, Visit $visit, Invoice $invoice, Payment $payment, RefundService $service): RedirectResponse
    {
        $this->stayOnSettlement($request, $visit, fn () => $service->reverseAndRecord($request->user(), $visit, $invoice, $payment,
            $request->only(['expected_branch_id', 'lock_version', 'payment_lock_version', 'reason', 'recording_error_only']),
            $request->only(['expected_branch_id', 'payment_method_id', 'reason_code', 'idempotency_key'])));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Receipt reversed and refund recorded. Someone else must now approve the refund.']);

        return redirect($this->settlementDestination($request, $visit));
    }

    public function decideRefund(Request $request, Visit $visit, string $refund, string $decision, RefundService $service): RedirectResponse
    {
        $this->stayOnSettlement($request, $visit, fn () => $service->decide($request->user(), $visit, $refund, $decision, $request->only(['expected_branch_id', 'reason_code', 'idempotency_key'])));
        Inertia::flash('toast', ['type' => 'success', 'message' => $decision === 'approved' ? 'Refund approved.' : 'Refund rejected.']);

        return redirect($this->settlementDestination($request, $visit));
    }

    /** BIL-5: record the print of an invoice (ORIGINAL, REVISED or COPY) and open its frozen print view. */
    public function issueInvoice(Request $request, Visit $visit, Invoice $invoice, IssuedBillingDocumentService $service): RedirectResponse
    {
        return $this->issued($request, $visit, fn () => $service->issue($request->user(), $visit, $invoice, null, $request->only(['expected_branch_id', 'idempotency_key'])));
    }

    /** BIL-5: the same for one receipt of the invoice. */
    public function issueReceipt(Request $request, Visit $visit, Invoice $invoice, Payment $payment, IssuedBillingDocumentService $service): RedirectResponse
    {
        return $this->issued($request, $visit, fn () => $service->issue($request->user(), $visit, $invoice, $payment, $request->only(['expected_branch_id', 'idempotency_key'])));
    }

    /** BIL-5: reprint an issued version as COPY. */
    public function reprintIssued(Request $request, Visit $visit, string $document, IssuedBillingDocumentService $service): RedirectResponse
    {
        return $this->issued($request, $visit, fn () => $service->reprint($request->user(), $visit, $document, $request->only(['expected_branch_id', 'idempotency_key'])));
    }

    public function showIssued(Request $request, Visit $visit, string $print, IssuedBillingDocumentService $service): Response
    {
        $data = $service->show($request->user(), $visit, $print);
        $from = $request->query('from');
        [$data['issued']['backUrl'], $data['issued']['backLabel']] = match ($from) {
            'payments' => [route('billing.payments', $visit, absolute: false), 'Back to payments'],
            'invoice' => [route('visits.invoice', $visit, absolute: false), 'Back to invoice'],
            'history' => [route('visits.history', $visit, absolute: false), 'Back to visit'],
            'bills' => [route('billing.pay-later-collections', absolute: false), 'Back to bills to collect'],
            default => [route('billing.show', $visit, absolute: false), 'Back to billing'],
        };
        // Page review 36: the document tabs keep the same way back.
        $data['issued']['from'] = in_array($from, ['payments', 'invoice', 'history'], true) ? $from : 'billing';

        return Inertia::render('Billing/Print', $data);
    }

    /** @param \Closure(): IssuedBillingDocumentPrint $action */
    private function issued(Request $request, Visit $visit, \Closure $action): RedirectResponse
    {
        $from = in_array($request->input('return_to'), ['billing', 'payments', 'invoice', 'history', 'bills'], true) ? (string) $request->input('return_to') : 'billing';
        $back = match ($from) {
            'payments' => route('billing.payments', $visit),
            'invoice' => route('visits.invoice', $visit),
            'history' => route('visits.history', $visit),
            'bills' => route('billing.pay-later-collections'),
            default => route('billing.show', $visit),
        };
        try {
            $print = $action();
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($back);
        }

        return redirect()->route('billing.issued.show', [$visit, $print->public_id, 'from' => $from]);
    }

    public function void(Request $request, Visit $visit, Invoice $invoice, InvoiceCorrectionService $service): RedirectResponse
    {
        $this->stayOnBilling($visit, fn () => $service->void($request->user(), $visit, $invoice, $request->only(['expected_branch_id', 'lock_version', 'reason'])));

        return to_route('billing.show', $visit);
    }

    public function adjustment(Request $request, Visit $visit, Invoice $invoice, InvoiceAdjustmentService $service): RedirectResponse
    {
        $this->stayOnBilling($visit, fn () => $service->add($request->user(), $visit, $invoice, $request->only(['expected_branch_id', 'lock_version', 'direction', 'input_type', 'input_value', 'reason', 'threshold_version', 'confirm_above_limit', 'idempotency_key'])));

        return to_route('billing.show', $visit);
    }

    public function reverseAdjustment(Request $request, Visit $visit, Invoice $invoice, string $adjustment, InvoiceAdjustmentService $service): RedirectResponse
    {
        $this->stayOnBilling($visit, fn () => $service->reverse($request->user(), $visit, $invoice, $adjustment, $request->only(['expected_branch_id', 'lock_version', 'reason', 'idempotency_key'])));

        return to_route('billing.show', $visit);
    }

    public function complete(Request $request, Visit $visit, CompleteVisitationService $service): RedirectResponse
    {
        $this->stayOnBilling($visit, fn () => $service->complete($request->user(), $visit, $request->only(['expected_branch_id', 'lock_version', 'visit_lock_version'])));

        return to_route('billing.show', $visit);
    }

    /**
     * BIL-14 (owner decisions 2026-11-07): the old live print addresses no longer show a PREVIEW. They go to the
     * visit's Billing page at Issued copies, where printing records a copy. Opening an old link prints nothing.
     * The route names stay: the Invoices page builds its recorded-print links from them (BIL-5b).
     */
    public function printInvoice(Request $request, Visit $visit, Invoice $invoice, BillingDirectoryService $directory): RedirectResponse
    {
        $data = $directory->detail($request->user(), $visit, $invoice, true); // Same permission and branch checks as before.
        abort_if($data['invoice']['status'] === 'draft', 404);

        return $this->toIssuedCopies($visit);
    }

    public function printReceipt(Request $request, Visit $visit, Invoice $invoice, Payment $payment, BillingDirectoryService $directory): RedirectResponse
    {
        $data = $directory->detail($request->user(), $visit, $invoice, true);
        abort_unless(in_array($payment->public_id, array_column($data['payments'], 'publicId'), true), 404);

        return $this->toIssuedCopies($visit);
    }

    private function toIssuedCopies(Visit $visit): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'info', 'message' => 'Print from here so the copy is recorded.']);

        return redirect(route('billing.show', $visit).'#issued-copies');
    }

    public function letterheadLogo(Request $request, Visit $visit, Invoice $invoice, string $asset, BranchLetterheadService $letterheads): BinaryFileResponse
    {
        $letterhead = $letterheads->forInvoice($request->user(), $visit, $invoice);
        abort_unless($letterhead->logo !== null && $letterhead->logo['url'] === route('billing.letterhead-logo', [$visit, $invoice, $asset], absolute: false), 404);
        $image = BusinessDetailAsset::query()->where('organisation_id', $request->user()->organisation_id)
            ->where('public_id', $asset)->whereNull('retired_at')->firstOrFail();
        abort_unless(Storage::disk('local')->exists($image->path), 404);

        return response()->file(Storage::disk('local')->path($image->path), ['Content-Type' => $image->mime,
            'Content-Disposition' => 'inline; filename="clinic-logo.'.($image->mime === 'image/png' ? 'png' : 'jpg').'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function settlementDestination(Request $request, Visit $visit): string
    {
        // Billing page 2: Approve from the Panel responsibility list returns to that list.
        return match ($request->input('return_to')) {
            'payments' => route('billing.payments', $visit),
            'panel-responsibility' => route('clinic.panel-responsibility'),
            'bills' => route('billing.pay-later-collections'),
            default => route('billing.show', $visit),
        };
    }

    private function stayOnSettlement(Request $request, Visit $visit, \Closure $action): void
    {
        try {
            $request->validate(['return_to' => ['sometimes', 'string', 'in:billing,payments,panel-responsibility,bills']]);
            $action();
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($this->settlementDestination($request, $visit));
        }
    }

    /**
     * NAV-02: a refused billing action must land back on this billing page, not on whatever
     * full page the session last recorded (the app sends Referrer-Policy: no-referrer).
     */
    private function stayOnFamilyBill(Visit $visit, \Closure $action): void
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('billing.family', $visit));
        }
    }

    private function stayOnBilling(Visit $visit, \Closure $action): void
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('billing.show', $visit));
        }
    }
}
