<?php

namespace App\Http\Controllers;

use App\Domain\Organisation\Inventory\Models\InventorySupplier;
use App\Domain\Organisation\Inventory\Services\SupplierSettingsDirectoryService;
use App\Domain\Organisation\Inventory\Services\SupplierSettingsService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SupplierSettingsController extends Controller
{
    public function index(Request $request, SupplierSettingsDirectoryService $directory): Response
    {
        $data = $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:200'], 'page' => ['sometimes', 'integer', 'min:1', 'max:10000']]);

        return Inertia::render('InventoryServicesSettings/Suppliers', $directory->index($this->actor($request), trim((string) ($data['q'] ?? '')), (int) ($data['page'] ?? 1)));
    }

    public function store(Request $request, SupplierSettingsService $service): RedirectResponse
    {
        // Page 14 (owner, 24 Dec 2026): "+ Add new seller" is a pop-up on Inventory › Setup › Suppliers too.
        $back = $request->input('from') === 'purchasing' ? 'inventory.suppliers' : 'supplier-settings.index';
        try {
            $service->create($this->actor($request), $request->except('from'));
        } catch (ValidationException $e) {
            throw $e->redirectTo(route($back));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Supplier added.']);

        return to_route($back);
    }

    public function active(Request $request, InventorySupplier $supplier, SupplierSettingsService $service): RedirectResponse
    {
        try {
            $service->setActive($this->actor($request), $supplier, $request->all());
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('supplier-settings.index'));
        }

        return to_route('supplier-settings.index');
    }

    public function update(Request $request, InventorySupplier $supplier, SupplierSettingsService $service): RedirectResponse
    {
        // Menu 3 (15 Dec 2026): the credit limit is set from Purchasing's Suppliers list, which gets the person back there.
        $back = $request->input('from') === 'purchasing' ? 'inventory.suppliers' : 'supplier-settings.index';
        try {
            $service->update($this->actor($request), $supplier, $request->all());
        } catch (ValidationException $e) {
            throw $e->redirectTo(route($back));
        }

        $fields = is_array($request->input('fields')) ? array_keys($request->input('fields')) : [];
        Inertia::flash('toast', ['type' => 'success', 'message' => $fields === ['credit_limit_sen'] ? 'Credit limit saved.' : 'Payment terms saved.']);

        return to_route($back);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
