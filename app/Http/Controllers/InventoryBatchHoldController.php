<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\InventoryBatchHoldService;
use App\Domain\Organisation\Inventory\Services\InventoryRecallService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InventoryBatchHoldController extends Controller
{
    /**
     * Owner, 21 Dec 2026 (prototype): Holds & recalls is one page. "Safety holds and recalls" lists the batches held at
     * this branch; "Batch holds and recalls" lists the recalls, from the existing recall page (recall_tab, recall_page).
     */
    public function index(Request $request, InventoryBatchHoldService $service, InventoryRecallService $recalls, BranchAccessService $branches): Response
    {
        $user = $request->user();
        $branch = $branches->activeBranch($user);
        $withRecalls = $branch !== null && $branch->organisation_id === $user->organisation_id && $branches->hasEffectiveAssignment($user, $branch);

        return Inertia::render('Inventory/BatchHolds', [
            'holds' => $service->page($user, $request->all()),
            'held' => $service->page($user, ['show' => 'held']),
            'recalls' => $withRecalls ? $recalls->page($user, $branch, ['tab' => $request->query('recall_tab'), 'page' => $request->query('recall_page')]) : null,
        ]);
    }

    public function store(Request $request, string $batch, string $action, InventoryBatchHoldService $service): RedirectResponse
    {
        try {
            $service->act($request->user(), $batch, $action, $request->all());
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('inventory.batch-holds'));
        }

        return to_route('inventory.batch-holds');
    }
}
