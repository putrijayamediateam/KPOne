<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\SupplierBillHoldService;
use App\Domain\Organisation\Inventory\Services\SupplierBillPaymentService;
use App\Domain\Organisation\Inventory\Services\SupplierClaimService;
use App\Domain\Organisation\Inventory\Services\SupplierInvoiceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** STK-22: supplier invoices matched against what was ordered and received. KPJaya pays nothing. */
final class SupplierInvoiceController extends Controller
{
    public function index(Request $request, SupplierInvoiceService $service, BranchAccessService $branches): Response
    {
        $branch = $branches->activeBranch($request->user());
        abort_unless($branch !== null && $branch->organisation_id === $request->user()->organisation_id, 404);

        return Inertia::render('Inventory/SupplierInvoices', ['invoices' => $service->page($request->user(), $branch, $request->query())]);
    }

    /** CSV downloads, first batch (owner, 15 Dec 2026): the bills of the list on screen. */
    public function download(Request $request, SupplierInvoiceService $service, BranchAccessService $branches): HttpResponse
    {
        $branch = $branches->activeBranch($request->user());
        abort_unless($branch !== null && $branch->organisation_id === $request->user()->organisation_id, 404);
        $file = $service->csv($request->user(), $branch, $request->only(['tab', 'pay']));

        return response($file['csv'], 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function store(Request $request, SupplierInvoiceService $service): RedirectResponse
    {
        try {
            $service->record($request->user(), $request->only(['expected_branch_id', 'idempotency_key', 'purchase_order_public_id', 'invoice_number', 'invoice_date', 'stated_total', 'lines']));
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('inventory.supplier-invoices'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Invoice recorded.']);

        return to_route('inventory.supplier-invoices');
    }

    public function decide(Request $request, string $supplierInvoice, string $decision, SupplierInvoiceService $service): RedirectResponse
    {
        try {
            $service->decide($request->user(), $supplierInvoice, $decision, $request->only(['expected_branch_id', 'lock_version', 'reason', 'note']));
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('inventory.supplier-invoices'));
        } catch (AuthorizationException $e) {
            // The recorder is refused on the page with the reason, not a bare 403.
            throw ValidationException::withMessages(['status' => $e->getMessage()])->redirectTo(route('inventory.supplier-invoices'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $decision === 'accepted' ? 'Invoice accepted.' : 'Invoice rejected.']);

        return to_route('inventory.supplier-invoices', ['tab' => $decision]);
    }

    /** STK-49: a matched or accepted bill was paid in Bukku. */
    public function paid(Request $request, string $supplierInvoice, SupplierBillPaymentService $service): RedirectResponse
    {
        try {
            $service->markPaid($request->user(), $supplierInvoice, $request->only(['expected_branch_id', 'idempotency_key', 'paid_on', 'reference']));
        } catch (ValidationException $e) {
            throw $e->redirectTo($this->back($request));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Recorded as paid in Bukku.']);

        return redirect()->to($this->back($request));
    }

    public function undoPaid(Request $request, string $payment, SupplierBillPaymentService $service): RedirectResponse
    {
        try {
            $service->undo($request->user(), $payment, $request->only(['expected_branch_id', 'idempotency_key', 'lock_version', 'reason', 'note']));
        } catch (ValidationException $e) {
            throw $e->redirectTo($this->back($request));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Paid in Bukku undone.']);

        return redirect()->to($this->back($request));
    }

    /** STK-64: hold an unpaid bill while a claim with the supplier is open. */
    public function hold(Request $request, string $supplierInvoice, SupplierBillHoldService $service): RedirectResponse
    {
        try {
            $service->hold($request->user(), $supplierInvoice, $request->only(['expected_branch_id', 'idempotency_key', 'reason', 'note']));
        } catch (ValidationException $e) {
            throw $e->redirectTo($this->back($request));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bill on hold. It is off the unpaid list until you release it.']);

        return redirect()->to($this->back($request));
    }

    public function releaseHold(Request $request, string $hold, SupplierBillHoldService $service): RedirectResponse
    {
        try {
            $service->release($request->user(), $hold, $request->only(['expected_branch_id', 'idempotency_key', 'lock_version']));
        } catch (ValidationException $e) {
            throw $e->redirectTo($this->back($request));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hold released. The bill is back on the unpaid list.']);

        return redirect()->to($this->back($request));
    }

    /** STK-74: open a supplier claim from the bill, optionally holding the bill in the same step. KPOne sends nothing. */
    public function openClaim(Request $request, string $supplierInvoice, SupplierClaimService $service): RedirectResponse
    {
        try {
            $service->open($request->user(), $supplierInvoice, $request->only(['expected_branch_id', 'idempotency_key', 'reason', 'note', 'claimed', 'lines', 'hold']));
        } catch (ValidationException $e) {
            throw $e->redirectTo($this->back($request));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Claim opened. Send it to the supplier outside KPJaya.']);

        return redirect()->to($this->back($request));
    }

    public function claimStep(Request $request, string $claim, string $step, SupplierClaimService $service): RedirectResponse
    {
        try {
            $service->step($request->user(), $claim, $step, $request->only(['expected_branch_id', 'idempotency_key', 'lock_version', 'sent_on', 'credit_note_reference', 'credit_note_amount', 'closed_reason']));
        } catch (ValidationException $e) {
            throw $e->redirectTo($this->back($request));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => ['sent' => 'Claim marked as sent.', 'credit_note' => 'Credit note recorded.', 'close' => 'Claim closed.'][$step] ?? 'Claim updated.']);

        return redirect()->to($this->back($request));
    }

    /** Back to the list the person was on: only a known tab and payment filter, never a supplied URL. */
    private function back(Request $request): string
    {
        $tab = in_array($request->input('tab'), ['waiting', 'matched', 'accepted', 'rejected'], true) ? (string) $request->input('tab') : null;
        $pay = in_array($request->input('pay'), SupplierInvoiceService::PAY_FILTERS, true) ? (string) $request->input('pay') : null;

        return route('inventory.supplier-invoices', array_filter(['tab' => $tab, 'pay' => $pay === 'all' ? null : $pay, 'claims' => $request->input('claims') === '1' ? '1' : null]));
    }
}
