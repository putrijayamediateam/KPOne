<?php

namespace App\Http\Controllers;

use App\Domain\Organisation\Inventory\Services\InventoryMovementService;
use App\Http\Requests\InventoryOpeningBalanceRequest;
use App\Http\Requests\InventoryTransferRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class InventoryMovementController extends Controller
{
    public function openingBalance(InventoryOpeningBalanceRequest $request, InventoryMovementService $service): RedirectResponse
    {
        try {
            $service->openingBalance($request->user(), $request->validated());
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('inventory.setup'));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Opening balance recorded.']);

        // Menu 8 (owner, 15 Dec 2026): the starting quantity is a step on the Setup page.
        return to_route('inventory.setup');
    }

    public function transfer(InventoryTransferRequest $request, InventoryMovementService $service): RedirectResponse
    {
        try {
            $service->transfer($request->user(), $request->validated());
        } catch (ValidationException $exception) {
            // Saved from the Stock adjustment pop-up (owner, 22 Dec 2026): the person stays on the page they were on.
            throw $request->input('from') === 'adjustment' ? $exception->redirectTo(url()->previous()) : $this->stayOnInventory($exception);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stock transferred.']);
        if ($request->input('from') === 'adjustment') {
            return redirect()->to(url()->previous());
        }

        return to_route('inventory.index');
    }

    /**
     * NAV-01: see InventoryReferenceController::stayOnInventory() - the same
     * fix, for the same reason, following OH-06d.
     */
    private function stayOnInventory(ValidationException $exception): ValidationException
    {
        return $exception->redirectTo(route('inventory.index'));
    }
}
