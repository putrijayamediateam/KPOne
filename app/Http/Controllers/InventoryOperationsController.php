<?php

namespace App\Http\Controllers;

use App\Domain\Organisation\Inventory\Models\InventoryStocktake;
use App\Domain\Organisation\Inventory\Models\InventorySupplier;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Models\StockRequest;
use App\Domain\Organisation\Inventory\Services\DeliveryArrivalService;
use App\Domain\Organisation\Inventory\Services\InventoryControlService;
use App\Domain\Organisation\Inventory\Services\InventoryPlanningSettingsService;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Inventory\Services\ReceiptCorrectionService;
use App\Domain\Organisation\Inventory\Services\ReceiptPhotoService;
use App\Domain\Organisation\Inventory\Services\ReceivingReviewService;
use App\Domain\Organisation\Inventory\Services\StockRequestService;
use App\Domain\Organisation\Inventory\Services\SupplierAdministrationService;
use App\Domain\Organisation\Inventory\Services\UnorderedItemService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryOperationsController extends Controller
{
    public function createSupplier(Request $request, SupplierAdministrationService $service): RedirectResponse
    {
        try {
            $service->create($request->user(), $request->only(['code', 'name', 'contact_name', 'business_email', 'business_phone', 'is_active']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Supplier created.');
    }

    public function updateSupplier(Request $request, InventorySupplier $supplier, SupplierAdministrationService $service): RedirectResponse
    {
        try {
            $service->update($request->user(), $supplier, $request->only(['name', 'contact_name', 'business_email', 'business_phone']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Supplier updated.');
    }

    public function supplierStatus(Request $request, InventorySupplier $supplier, SupplierAdministrationService $service): RedirectResponse
    {
        try {
            $data = $request->validate(['is_active' => ['required', 'boolean']]);
            $service->setActive($request->user(), $supplier, $data['is_active']);
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success($data['is_active'] ? 'Supplier activated.' : 'Supplier deactivated.');
    }

    public function createPurchaseOrder(Request $request, ProcurementService $service): RedirectResponse
    {
        try {
            $service->create($request->user(), $request->only(['expected_branch_id', 'supplier_public_id', 'destination_location_public_id', 'lines']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Purchase Order draft created.');
    }

    public function updatePurchaseOrder(Request $request, PurchaseOrder $purchaseOrder, ProcurementService $service): RedirectResponse
    {
        try {
            $service->updateDraft($request->user(), $purchaseOrder, $request->only(['expected_branch_id', 'lock_version', 'supplier_public_id', 'destination_location_public_id', 'lines']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Purchase Order draft updated.');
    }

    public function submitPurchaseOrder(Request $request, PurchaseOrder $purchaseOrder, ProcurementService $service): RedirectResponse
    {
        try {
            $service->submit($request->user(), $purchaseOrder, $request->only(['expected_branch_id', 'lock_version']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Purchase Order submitted.');
    }

    public function approvePurchaseOrder(Request $request, PurchaseOrder $purchaseOrder, ProcurementService $service): RedirectResponse
    {
        try {
            $service->approve($request->user(), $purchaseOrder, $request->only(['expected_branch_id', 'lock_version']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Purchase Order approved.');
    }

    public function updatePlanningSettings(Request $request, InventoryPlanningSettingsService $service): RedirectResponse
    {
        try {
            $service->update($request->user(), $request->only(['weekly_budget_rm', 'branch_target_days', 'lock_version']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Purchase budget and branch target saved.');
    }

    public function sendBackPurchaseOrder(Request $request, PurchaseOrder $purchaseOrder, ProcurementService $service): RedirectResponse
    {
        try {
            $service->sendBack($request->user(), $purchaseOrder, $request->only(['expected_branch_id', 'lock_version', 'reason']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Purchase Order sent back to draft.');
    }

    public function cancelPurchaseOrder(Request $request, PurchaseOrder $purchaseOrder, ProcurementService $service): RedirectResponse
    {
        try {
            $service->cancel($request->user(), $purchaseOrder, $request->only(['expected_branch_id', 'lock_version', 'reason']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Purchase Order cancelled.');
    }

    public function closePurchaseOrder(Request $request, PurchaseOrder $purchaseOrder, ProcurementService $service): RedirectResponse
    {
        try {
            $service->close($request->user(), $purchaseOrder, $request->only(['expected_branch_id', 'lock_version']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Purchase Order closed.');
    }

    /** STK-21: close the rest of a partly received order. */
    public function shortClosePurchaseOrder(Request $request, PurchaseOrder $purchaseOrder, ProcurementService $service): RedirectResponse
    {
        try {
            $service->shortClose($request->user(), $purchaseOrder, $request->only(['expected_branch_id', 'lock_version', 'reason', 'note']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        } catch (AuthorizationException $exception) {
            // The raiser of an order is refused on the Inventory page itself, with the reason, not a bare 403.
            throw $this->stayOnInventory(ValidationException::withMessages(['purchase_order' => $exception->getMessage()]));
        }

        return $this->success('The rest of the order is closed. Nothing more will be received on it.');
    }

    /** Menu 4 (owner pick C, 15 Dec 2026): staff note that a delivery arrived; it never moves stock. */
    public function recordDeliveryArrival(Request $request, PurchaseOrder $purchaseOrder, DeliveryArrivalService $service): RedirectResponse
    {
        try {
            $service->record($request->user(), $purchaseOrder, $request->only(['expected_branch_id', 'lock_version', 'idempotency_key', 'boxes', 'note']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Delivery noted. The receiver will see it on PO receiving.');
    }

    /** STK-73: the receiver records an item the supplier delivered that is not on the order; it goes in under a hold. */
    public function recordUnorderedItem(Request $request, PurchaseOrder $purchaseOrder, UnorderedItemService $service): RedirectResponse
    {
        try {
            $service->record($request->user(), $purchaseOrder, $request->only(['expected_branch_id', 'lock_version', 'idempotency_key', 'sku_public_id', 'quantity', 'batch_number', 'expiry_date', 'delivery_reference']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Item recorded and on hold. A Finance Officer or Director decides what happens to it.');
    }

    /** STK-73: a Finance Officer or Director, never the receiver, adds the item to the order or returns it to the supplier. */
    public function decideUnorderedItem(Request $request, string $unorderedItem, UnorderedItemService $service): RedirectResponse
    {
        try {
            $service->decide($request->user(), $unorderedItem, $request->only(['expected_branch_id', 'lock_version', 'idempotency_key', 'decision', 'reason', 'credit_note_reference']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success($request->input('decision') === 'add' ? 'Added to the order. The stock can be used now.' : 'Returned to the supplier. The stock is out.');
    }

    public function receivePurchaseOrder(Request $request, PurchaseOrder $purchaseOrder, ProcurementService $service): RedirectResponse
    {
        try {
            $data = $request->validate([
                'receipt_session_nonce' => ['required', 'uuid'],
            ]);
            $submittedNonce = Str::lower($data['receipt_session_nonce']);
            $currentNonce = InventoryController::currentReceiptSessionNonce($request, $request->user());

            if ($currentNonce === null || ! hash_equals($currentNonce, $submittedNonce)) {
                throw ValidationException::withMessages([
                    'receipt_session_nonce' => 'The secure receipt session expired. Reload Inventory before receiving stock.',
                ]);
            }

            // STK-62b: a receipt is posted only with at least one photo of the delivery order.
            app(ReceiptPhotoService::class)->receive($request->user(), $purchaseOrder, $request->only(['expected_branch_id', 'lock_version', 'idempotency_key', 'delivery_reference', 'review_public_id', 'review_lock_version', 'lines']), (array) $request->file('photos', []));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Goods Receipt posted.');
    }

    public function requestReceivingReview(Request $request, PurchaseOrder $purchaseOrder, ReceivingReviewService $service): RedirectResponse
    {
        try {
            $data = $request->validate(['receipt_session_nonce' => ['required', 'uuid']]);
            $nonce = InventoryController::currentReceiptSessionNonce($request, $request->user());
            if ($nonce === null || ! hash_equals($nonce, Str::lower($data['receipt_session_nonce']))) {
                throw ValidationException::withMessages(['receipt_session_nonce' => 'The secure receipt session expired. Reload Inventory before receiving stock.']);
            }
            $service->request($request->user(), $purchaseOrder, $request->only(['expected_branch_id', 'lock_version', 'retry_key', 'kind', 'delivery_reference', 'lines', 'receipt_public_id', 'reason']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Delivery exception requested. A different authorised person must approve before posting.');
    }

    public function approveReceivingReview(Request $request, string $review, ReceivingReviewService $service): RedirectResponse
    {
        try {
            $service->approve($request->user(), $review, $request->only(['expected_branch_id', 'lock_version', 'retry_key']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Delivery exception approved. The original receiver may post the unchanged delivery.');
    }

    public function reverseReceivingReceipt(Request $request, string $review, ReceiptCorrectionService $service): RedirectResponse
    {
        try {
            $data = $request->validate(['receipt_session_nonce' => ['required', 'uuid']]);
            $nonce = InventoryController::currentReceiptSessionNonce($request, $request->user());
            if ($nonce === null || ! hash_equals($nonce, Str::lower($data['receipt_session_nonce']))) {
                throw ValidationException::withMessages(['receipt_session_nonce' => 'The secure receipt session expired. Reload Inventory before receiving stock.']);
            }

            $service->reverse($request->user(), $review, $request->only(['expected_branch_id', 'review_lock_version', 'idempotency_key']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Reversing receipt correction posted. Original evidence retained.');
    }

    public function createStockRequest(Request $request, StockRequestService $service): RedirectResponse
    {
        try {
            $service->create($request->user(), $request->only(['expected_branch_id', 'source_location_public_id', 'destination_location_public_id', 'lines', 'retry_key']));
        } catch (ValidationException $exception) {
            // STK-31: a request sent from "Stock other branches need" stays on that page when refused.
            throw $request->input('from') === 'branch-replenishment'
                ? $exception->redirectTo(route('inventory.branch-replenishment'))
                : $this->stayOnInventory($exception);
        }

        if ($request->input('from') === 'branch-replenishment') {
            // STK-31: stay on the page the request came from; it is approved and sent from Inventory operations.
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Stock Request submitted. Approve and send it in Inventory operations.']);

            return to_route('inventory.branch-replenishment');
        }

        return $this->success('Stock Request submitted.');
    }

    public function approveStockRequest(Request $request, StockRequest $stockRequest, StockRequestService $service): RedirectResponse
    {
        try {
            $service->approve($request->user(), $stockRequest, $request->only(['expected_branch_id', 'lock_version']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Stock Request approved.');
    }

    public function rejectStockRequest(Request $request, StockRequest $stockRequest, StockRequestService $service): RedirectResponse
    {
        try {
            $service->reject($request->user(), $stockRequest, $request->only(['expected_branch_id', 'lock_version', 'reason']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Stock Request rejected.');
    }

    public function withdrawStockRequest(Request $request, StockRequest $stockRequest, StockRequestService $service): RedirectResponse
    {
        try {
            $service->withdraw($request->user(), $stockRequest, $request->only(['expected_branch_id', 'lock_version']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Request withdrawn.');
    }

    public function dispatchStockRequest(Request $request, StockRequest $stockRequest, StockRequestService $service): RedirectResponse
    {
        try {
            $service->dispatch($request->user(), $stockRequest, $request->only(['expected_branch_id', 'lock_version', 'dispatch_idempotency_key', 'lines']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Transfer dispatched.');
    }

    public function receiveStockRequest(Request $request, StockRequest $stockRequest, StockRequestService $service): RedirectResponse
    {
        try {
            $service->receive($request->user(), $stockRequest, $request->only(['expected_branch_id', 'lock_version', 'receive_idempotency_key', 'lines']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Transfer received.');
    }

    public function resolveTransferDifference(Request $request, StockRequest $stockRequest, StockRequestService $service): RedirectResponse
    {
        try {
            $service->resolveDifference($request->user(), $stockRequest, $request->only(['expected_branch_id', 'lock_version', 'retry_key', 'difference_public_id', 'outcome', 'reference']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Transfer difference resolved. The original receipt evidence is kept.');
    }

    public function createStocktake(Request $request, InventoryControlService $service): RedirectResponse
    {
        try {
            $service->createStocktake($request->user(), $request->only(['expected_branch_id', 'location_public_id']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Stocktake draft created.');
    }

    public function startStocktake(Request $request, InventoryStocktake $stocktake, InventoryControlService $service): RedirectResponse
    {
        try {
            $service->startCounting($request->user(), $stocktake, $request->only(['expected_branch_id', 'lock_version']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Stocktake counting started.');
    }

    public function countStocktake(Request $request, InventoryStocktake $stocktake, InventoryControlService $service): RedirectResponse
    {
        try {
            $service->recordCounts($request->user(), $stocktake, $request->only(['expected_branch_id', 'lock_version', 'lines']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Stocktake sent for review.');
    }

    public function postStocktake(Request $request, InventoryStocktake $stocktake, InventoryControlService $service): RedirectResponse
    {
        try {
            $service->postStocktake($request->user(), $stocktake, $request->only(['expected_branch_id', 'lock_version']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Stocktake posted.');
    }

    public function cancelStocktake(Request $request, InventoryStocktake $stocktake, InventoryControlService $service): RedirectResponse
    {
        try {
            $service->cancelStocktake($request->user(), $stocktake, $request->only(['expected_branch_id', 'lock_version']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Stocktake cancelled.');
    }

    public function adjustment(Request $request, InventoryControlService $service): RedirectResponse
    {
        try {
            $service->adjust($request->user(), $request->only(['expected_branch_id', 'location_public_id', 'sku_public_id', 'batch_public_id', 'direction', 'quantity', 'reason_code', 'reason_note', 'idempotency_key']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Inventory adjustment posted.');
    }

    /** STK-30b: the saved level for the chosen location and SKU, so the form can show it and send its version. */
    public function currentReorderLevel(Request $request, InventoryControlService $service): JsonResponse
    {
        return response()->json(['level' => $service->currentReorderLevel($request->user(), $request->only(['expected_branch_id', 'location_public_id', 'sku_public_id']))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function reorderLevel(Request $request, InventoryControlService $service): RedirectResponse
    {
        try {
            $service->setReorderLevel($request->user(), $request->only(['expected_branch_id', 'location_public_id', 'sku_public_id', 'reorder_level', 'max_level', 'expected_lock_version', 'idempotency_key']));
        } catch (ValidationException $exception) {
            throw $this->stayOnInventory($exception);
        }

        return $this->success('Reorder level updated.');
    }

    private function success(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route($this->returnRoute());
    }

    /**
     * NAV-01: see InventoryReferenceController::stayOnInventory() - the same
     * fix, for the same reason, following OH-06d. Every action on this
     * controller is submitted only from the Inventory Operations panel.
     */
    private function stayOnInventory(ValidationException $exception): ValidationException
    {
        return $exception->redirectTo(route($this->returnRoute()));
    }

    /** Menus 2 to 4 (15 Dec 2026): an action sent from Transfer stock, Purchase orders or PO receiving returns there; anything else to the Stock page. */
    private function returnRoute(): string
    {
        return match (request()->input('from')) {
            'transfers' => 'inventory.transfers',
            'purchase-orders' => 'inventory.purchase-orders',
            'receiving' => 'inventory.receiving',
            'central-store' => 'inventory.central-store',
            'reorder-levels' => 'inventory.reorder-levels',
            'reorder-suggestions' => 'inventory.reorder-suggestions',
            default => 'inventory.index',
        };
    }

    public function receiptPhoto(Request $request, string $photo, ReceiptPhotoService $service): StreamedResponse
    {
        $file = $service->open($request->user(), $photo);

        return Storage::disk(ReceiptPhotoService::DISK)->response($file['path'], null, [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
