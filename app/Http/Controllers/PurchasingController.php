<?php

namespace App\Http\Controllers;

use App\Domain\Organisation\Inventory\Services\PurchasingActivityService;
use App\Domain\Organisation\Inventory\Services\SupplierAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): Purchasing reads. The rules live in the services. */
final class PurchasingController extends Controller
{
    public function suppliers(Request $request, SupplierAccountService $service): Response
    {
        return Inertia::render('Inventory/PurchasingSuppliers', ['suppliers' => $service->page($request->user(), $request->query())]);
    }

    public function activity(Request $request, PurchasingActivityService $service): JsonResponse
    {
        return response()->json($service->summary($request->user()));
    }
}
