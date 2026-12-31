<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Services\BillingApprovalLimitAdministrationService;
use App\Domain\Visit\Billing\Services\InvoiceAdjustmentLimitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BillingApprovalLimitController extends Controller
{
    public function index(Request $request, BranchAccessService $branchAccess, BillingApprovalLimitAdministrationService $service): Response
    {
        $branch = $branchAccess->activeBranch($request->user());
        abort_unless($branch !== null, 404);

        return Inertia::render('BillingApprovalLimits/Index', $service->page($request->user(), $branch));
    }

    public function store(Request $request, BranchAccessService $branchAccess, BillingApprovalLimitAdministrationService $service): RedirectResponse
    {
        $branch = $this->branch($request, $branchAccess);
        try {
            $service->setLimit($request->user(), $branch, $request->only(['user_id', 'capability', 'limit_sen']));
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route($this->home($request)));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Billing approval limit saved.')]);

        return to_route($this->home($request));
    }

    public function adjustmentThreshold(Request $request, InvoiceAdjustmentLimitService $service): RedirectResponse
    {
        try {
            $service->save($request->user(), $request->only(['expected_branch_id', 'lock_version', 'limit_sen', 'idempotency_key']));
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route($this->home($request)));
        }

        return to_route($this->home($request));
    }

    public function clear(Request $request, BranchAccessService $branchAccess, BillingApprovalLimitAdministrationService $service): RedirectResponse
    {
        $branch = $this->branch($request, $branchAccess);
        try {
            $service->clearLimit($request->user(), $branch, $request->only(['user_id', 'capability']));
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route($this->home($request)));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Billing approval limit cleared.')]);

        return to_route($this->home($request));
    }

    /** Settings > Payments shows the limits under the payment methods, so a change made there stays there. */
    private function home(Request $request): string
    {
        return $request->boolean('on_payments') && $request->user()->can('payment_methods.manage.organisation') ? 'payment-methods.index' : 'billing-approval-limits.index';
    }

    private function branch(Request $request, BranchAccessService $branchAccess): Branch
    {
        $branch = $branchAccess->activeBranch($request->user());
        abort_unless($branch !== null, 404);
        $expectedBranchId = filter_var($request->input('expected_branch_id'), FILTER_VALIDATE_INT);
        abort_unless($expectedBranchId === $branch->id, 422);

        return $branch;
    }
}
