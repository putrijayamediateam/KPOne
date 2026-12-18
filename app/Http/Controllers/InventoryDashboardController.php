<?php

namespace App\Http\Controllers;

use App\Domain\Organisation\Inventory\Services\InventoryDashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Inventory build, slice 4 (owner, 18 Dec 2026): the Reports dashboard from the prototype; read only. */
final class InventoryDashboardController extends Controller
{
    public function __invoke(Request $request, InventoryDashboardService $service): Response
    {
        $filters = $request->validate([
            'period' => ['nullable', 'string', 'in:'.implode(',', array_map('strval', array_keys(InventoryDashboardService::PERIODS)))],
            'branch' => ['nullable', 'string', 'max:20'],
            'metric' => ['nullable', 'string', 'in:units,sales'],
        ]);

        return Inertia::render('Inventory/Dashboard', ['dashboard' => $service->page($request->user(), $filters)]);
    }
}
