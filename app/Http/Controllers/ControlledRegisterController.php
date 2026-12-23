<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\ControlledRegisterService;
use App\Domain\Organisation\Models\Branch;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** STK-24: the controlled-drug register (DRAFT pending pharmacist review), read from the stock ledger. */
final class ControlledRegisterController extends Controller
{
    public function index(Request $request, ControlledRegisterService $service, BranchAccessService $branches): Response
    {
        return Inertia::render('Inventory/ControlledRegister', ['register' => $service->index($request->user(), $this->branch($request, $branches))]);
    }

    public function show(Request $request, string $sku, ControlledRegisterService $service, BranchAccessService $branches): Response
    {
        return Inertia::render('Inventory/ControlledRegisterShow', ['register' => $service->register($request->user(), $this->branch($request, $branches), $sku, $request->query())]);
    }

    public function print(Request $request, string $sku, ControlledRegisterService $service, BranchAccessService $branches): Response
    {
        return Inertia::render('Inventory/ControlledRegisterPrint', ['register' => $service->printable($request->user(), $this->branch($request, $branches), $sku, $request->query())]);
    }

    /** STK-24: pressing Print records the print (a POST, as DSP-6b); opening the print page writes nothing. */
    public function recordPrint(Request $request, string $sku, ControlledRegisterService $service): JsonResponse
    {
        $service->recordPrint($request->user(), $sku, $request->only(['expected_branch_id', 'from', 'to']));

        return response()->json(['recorded' => true]);
    }

    public function check(Request $request, string $sku, ControlledRegisterService $service): RedirectResponse
    {
        // Checked from the list's pop-up (owner, 22 Dec 2026): the person stays on the list.
        $back = $request->input('from') === 'list' ? route('inventory.controlled-register') : route('inventory.controlled-register.show', ['sku' => $sku]);
        try {
            $service->check($request->user(), $sku, $request->only(['expected_branch_id', 'idempotency_key', 'seen_movement_id', 'seen_check_sequence', 'counted']));
        } catch (ValidationException $e) {
            throw $e->redirectTo($back);
        } catch (AuthorizationException $e) {
            // A refused second-person check stays on the register with its reason, not a bare 403.
            throw ValidationException::withMessages(['counted' => $e->getMessage()])->redirectTo($back);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Check recorded.']);

        return redirect($back);
    }

    /** STK-40b: the reason for a check that differs, added afterwards by the person who recorded it. */
    public function addReason(Request $request, string $sku, string $check, ControlledRegisterService $service): RedirectResponse
    {
        $back = route('inventory.controlled-register.show', ['sku' => $sku]);
        try {
            $service->addReason($request->user(), $check, $request->only(['expected_branch_id', 'idempotency_key', 'reason', 'note']));
        } catch (ValidationException $e) {
            throw $e->redirectTo($back);
        } catch (AuthorizationException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()])->redirectTo($back);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Reason added.']);

        return redirect($back);
    }

    private function branch(Request $request, BranchAccessService $branches): Branch
    {
        $branch = $branches->activeBranch($request->user());
        abort_unless($branch !== null && $branch->organisation_id === $request->user()->organisation_id && $branches->hasEffectiveAssignment($request->user(), $branch), 404);

        return $branch;
    }
}
