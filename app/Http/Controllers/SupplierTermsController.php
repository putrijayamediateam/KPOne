<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\InvoiceNameCheckService;
use App\Domain\Organisation\Inventory\Services\PackConversionDirectory;
use App\Domain\Organisation\Inventory\Services\SupplierTermsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** STK-13: the supplier price list and lead time per SKU. Business rules live in SupplierTermsService. */
final class SupplierTermsController extends Controller
{
    private const FIELDS = ['expected_branch_id', 'idempotency_key', 'pack_description', 'pack_quantity', 'pack_price_sen', 'lead_time_days', 'minimum_order_packs', 'is_preferred', 'supplier_invoice_name'];

    public function index(Request $request, SupplierTermsService $service): Response
    {
        return Inertia::render('Inventory/SupplierTerms', ['terms' => $service->page($request->user(), $request->query()),
            // STK-65b: names from supplier invoices that wait for the supplier manager.
            'nameChecks' => app(InvoiceNameCheckService::class)->waiting($request->user()),
            // UI parity (owner, 20 Dec 2026): pack size changes waiting for a check, as on the prototype's Pack sizes page.
            'packChanges' => app(PackConversionDirectory::class)->waitingList($request->user(), (string) (app(BranchAccessService::class)->activeBranch($request->user())?->timezone ?: config('app.timezone')))]);
    }

    public function store(Request $request, SupplierTermsService $service): RedirectResponse
    {
        try {
            $service->create($request->user(), $request->only([...self::FIELDS, 'supplier_public_id', 'sku_public_id']));
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('inventory.supplier-terms'));
        }

        return to_route('inventory.supplier-terms');
    }

    public function update(Request $request, string $term, SupplierTermsService $service): RedirectResponse
    {
        try {
            $service->update($request->user(), $term, $request->only([...self::FIELDS, 'lock_version', 'is_active']));
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('inventory.supplier-terms'));
        }

        return to_route('inventory.supplier-terms');
    }

    public function resolveName(Request $request, string $check, string $decision, InvoiceNameCheckService $service): RedirectResponse
    {
        try {
            $service->resolve($request->user(), $check, $decision, $request->only(['expected_branch_id', 'lock_version', 'idempotency_key', 'term_public_id']));
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('inventory.supplier-terms'));
        }

        return to_route('inventory.supplier-terms');
    }
}
