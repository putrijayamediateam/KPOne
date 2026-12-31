<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Approvals\ApprovalInbox;
use App\Domain\Clinical\Dispensary\Services\DispensaryListService;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\InventorySku;
use App\Domain\Organisation\Inventory\Services\CentralStoreService;
use App\Domain\Organisation\Inventory\Services\DifferenceReportService;
use App\Domain\Organisation\Inventory\Services\GovernedStockService;
use App\Domain\Organisation\Inventory\Services\HandCostPageService;
use App\Domain\Organisation\Inventory\Services\InventoryControlService;
use App\Domain\Organisation\Inventory\Services\InventoryDirectoryService;
use App\Domain\Organisation\Inventory\Services\InventoryOperationsDirectoryService;
use App\Domain\Organisation\Inventory\Services\InventoryPickerService;
use App\Domain\Organisation\Inventory\Services\InventoryReferenceAdministrationService;
use App\Domain\Organisation\Inventory\Services\InventoryReportExportService;
use App\Domain\Organisation\Inventory\Services\InventoryReportPeriod;
use App\Domain\Organisation\Inventory\Services\MedicineSalesReportService;
use App\Domain\Organisation\Inventory\Services\OpeningImportService;
use App\Domain\Organisation\Inventory\Services\PurchaseRequestService;
use App\Domain\Organisation\Inventory\Services\ReceivingLogService;
use App\Domain\Organisation\Inventory\Services\ReceivingReviewService;
use App\Domain\Organisation\Inventory\Services\ReorderLevelsPageService;
use App\Domain\Organisation\Inventory\Services\StockListService;
use App\Domain\Organisation\Inventory\Services\StockValuationReportService;
use App\Domain\Organisation\Inventory\Services\SupplierReturnService;
use App\Domain\Organisation\Inventory\Services\TransferSourceStockService;
use App\Domain\Organisation\Inventory\Services\UnorderedItemService;
use App\Domain\Organisation\Models\Branch;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    private const RECEIPT_SESSION_SCOPE_KEY = 'inventory.receipts.session_scope.v3';

    private const RECEIPT_SCOPE_PURPOSE = 'kpone.inventory.receipts.remember.v2';

    /** Menu 7 (owner, 15 Dec 2026): Activity is the movements list of the Stock page, on its own menu. */
    public function activity(Request $request, InventoryDirectoryService $directory, InventoryOperationsDirectoryService $operations, BranchAccessService $branches): Response
    {
        return $this->__invoke($request, $directory, $operations, $branches);
    }

    /** Owner, 21 Dec 2026: the Stock list's Movement pop-up, as JSON. */
    public function movement(Request $request, StockListService $stockList): JsonResponse
    {
        return response()->json($stockList->movement($request->user(), $this->movementQuery($request)));
    }

    public function movementDownload(Request $request, StockListService $stockList): HttpResponse
    {
        $file = $stockList->movementCsv($request->user(), $this->movementQuery($request));

        return response($file['csv'], 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** @return array{code:string,batch:?string,branch:?string} */
    private function movementQuery(Request $request): array
    {
        /** @var array{code:string,batch?:?string,branch?:?string} $data */
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'batch' => ['nullable', 'string', 'max:100'],
            'branch' => ['nullable', 'string', 'max:20'],
        ]);

        return ['code' => $data['code'], 'batch' => $data['batch'] ?? null, 'branch' => $data['branch'] ?? null];
    }

    /** Menu 8 (owner, 15 Dec 2026): Setup is the Stock page showing only its setup steps, on its own menu. */
    public function setup(Request $request, InventoryDirectoryService $directory, InventoryOperationsDirectoryService $operations, BranchAccessService $branches): Response
    {
        return $this->__invoke($request, $directory, $operations, $branches)->with('setupPage', true);
    }

    /** CSV downloads, first batch (owner, 15 Dec 2026): Activity or Live stock, with the page's filters. */
    public function download(Request $request, string $kind, InventoryDirectoryService $directory, InventoryReportExportService $reports): HttpResponse
    {
        // CSV downloads, second batch (owner, 15 Dec 2026): the other pages' files, with each page's own filters.
        $file = in_array($kind, InventoryReportExportService::KINDS, true)
            ? $reports->csv($request->user(), $kind, $request->query())
            : $directory->csv($request->user(), $kind === 'activity' ? 'activity' : 'stock', $this->directoryFilters($request, $kind === 'activity' ? 'movements' : 'batches'));

        return response($file['csv'], 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** @return array{tab:string,search:?string,location:?string,status:?string,movement_type:?string,date_from:?string,date_to:?string,batch:?string,page:int} */
    private function directoryFilters(Request $request, ?string $tab = null): array
    {
        $data = $request->validate([
            'tab' => ['sometimes', Rule::in(['stock', 'batches', 'movements'])],
            'search' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'returns'])],
            'movement_type' => ['nullable', Rule::in(InventoryDirectoryService::MOVEMENT_TYPES)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'batch' => ['nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
        ]);

        return [
            'tab' => $tab ?? ($request->routeIs('inventory.activity') ? 'movements' : ($data['tab'] ?? 'stock')),
            'search' => isset($data['search']) ? trim($data['search']) : null,
            'location' => $data['location'] ?? null,
            'status' => $data['status'] ?? null,
            'movement_type' => $data['movement_type'] ?? null,
            'date_from' => $data['date_from'] ?? null,
            'date_to' => $data['date_to'] ?? null,
            'batch' => isset($data['batch']) ? trim($data['batch']) : null,
            'page' => (int) ($data['page'] ?? 1),
        ];
    }

    public function __invoke(Request $request, InventoryDirectoryService $directory, InventoryOperationsDirectoryService $operations, BranchAccessService $branches): Response
    {
        $filters = $this->directoryFilters($request);
        $actor = $request->user();
        $operationDirectory = $operations->directory($actor);
        $activeBranch = $branches->activeBranch($actor);
        abort_unless($activeBranch && $activeBranch->id === $operationDirectory['expectedBranchId'], 404);

        return Inertia::render('Inventory/Index', [
            'receiving' => Inertia::optional(fn () => app(ReceivingReviewService::class)->page($actor, $request->query())),
            'inventory' => $directory->directory($actor, $filters),
            'operations' => $operationDirectory,
            // Slice 3 (owner, 18 Dec 2026): the prototype's "Waiting for you" box, from the approvals inbox and this page's data.
            // Purchase orders and store requests are already counted by this page's own rows.
            'waitingForYou' => [...array_filter(app(ApprovalInbox::class)->waitingIn($actor, 'Stock'), fn (array $row): bool => ! in_array($row['key'], ['purchase_order', 'store_request'], true)), ...InventoryOperationsDirectoryService::waitingItems($operationDirectory)],
            // Owner, 18 Dec 2026 (3:39pm): the Stock list as in the prototype, on /inventory only.
            'stockList' => $request->routeIs('inventory.index') ? app(StockListService::class)->page($actor, $request->query()) : null,
            'receiptMemoryContext' => $this->receiptMemoryContext($request, $actor, $activeBranch),
            'referenceData' => $this->referenceData($actor, $activeBranch),
            // STK-45: Report a difference and "My reports", for P10 holders only.
            'differences' => $actor->can(DifferenceReportService::PERMISSION) ? ['canReport' => true, 'expectedBranchId' => $activeBranch->id, 'myReports' => app(DifferenceReportService::class)->myReports($actor)] : ['canReport' => false],
            // STK-60: the store's request day for the off-day warning on the stock request form, and the reminder. Null for
            // anyone who cannot start a stock request, or when there is no store.
            'storeDay' => app(CentralStoreService::class)->requestFormContext($actor, $activeBranch),
            // STK-47: the Central store link, for holders of the warehouse permission only.
            'canViewCentralStore' => CentralStoreService::canOpen($actor),
            // CSV downloads, first batch (owner, 15 Dec 2026).
            'canDownload' => ['activity' => $actor->can(InventoryDirectoryService::ACTIVITY_EXPORT_PERMISSION), 'stock' => $actor->can(InventoryDirectoryService::STOCK_EXPORT_PERMISSION)],
        ]);
    }

    /**
     * Inventory rebuild, Menu 2 (owner, 15 Dec 2026): Transfer stock is the Stock page's Transfers section on its own
     * page, with the same data and forms; every action still goes through InventoryOperationsController.
     */
    public function transfers(Request $request, InventoryOperationsDirectoryService $operations, BranchAccessService $branches): Response
    {
        $actor = $request->user();
        $operationDirectory = $operations->directory($actor);
        $activeBranch = $branches->activeBranch($actor);
        abort_unless($activeBranch && $activeBranch->id === $operationDirectory['expectedBranchId'], 404);
        // Live stock's Move links here with the medicine's SKU code; it is found through the same picker as the form.
        $code = $request->validate(['medicine' => ['nullable', 'string', 'max:100']])['medicine'] ?? null;
        $match = $code === null ? null : collect(app(InventoryPickerService::class)->choices($actor, $activeBranch, 'skus', 'operations', $code))
            ->first(fn (array $choice): bool => strcasecmp((string) $choice['code'], $code) === 0);

        return Inertia::render('Inventory/Transfers', [
            'prefillSku' => $match === null ? null : ['value' => (string) $match['publicId'], 'label' => $match['code'].' · '.$match['name']],
            // Menu 3: Reorder suggestions' "Transfer request" hands over the ticked lines and the location that needs them.
            'prefill' => $operationDirectory['permissions']['createRequests'] ?? false ? app(PurchaseRequestService::class)->prefill($actor, $activeBranch, $request->query()) : null,
            'waiting' => InventoryOperationsDirectoryService::waitingForActor($operationDirectory),
            'operations' => $operationDirectory,
            'receiptMemoryContext' => $this->receiptMemoryContext($request, $actor, $activeBranch),
            'storeDay' => app(CentralStoreService::class)->requestFormContext($actor, $activeBranch, true),
            'canViewCentralStore' => CentralStoreService::canOpen($actor),
        ]);
    }

    /**
     * Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): Purchase orders under Purchasing. The Stock page's Receive
     * and order section on its own page, with the same forms and data; every action returns here. Reorder suggestions'
     * "Purchase order" hands over the ticked lines and the location to deliver to.
     */
    public function purchaseOrders(Request $request, InventoryOperationsDirectoryService $operations, BranchAccessService $branches): Response
    {
        $actor = $request->user();
        $operationDirectory = $operations->directory($actor);
        $activeBranch = $branches->activeBranch($actor);
        abort_unless($activeBranch && $activeBranch->id === $operationDirectory['expectedBranchId'], 404);

        return Inertia::render('Inventory/PurchaseOrders', [
            'prefill' => $operationDirectory['permissions']['createPurchaseOrders'] ?? false ? app(PurchaseRequestService::class)->prefill($actor, $activeBranch, $request->query()) : null,
            'operations' => $operationDirectory,
            'receiptMemoryContext' => $this->receiptMemoryContext($request, $actor, $activeBranch),
            'canDownload' => InventoryReportExportService::mayDownload($actor, 'purchase-orders'),
            // Owner, 21 Dec 2026 (prototype): Receiving reviews, Delivery problems and Corrections after posting above the PO table.
            'unorderedItems' => app(UnorderedItemService::class)->page($actor),
            'receiving' => fn () => app(ReceivingReviewService::class)->page($actor, $request->query()),
        ]);
    }

    /** Owner, 18 Dec 2026 (3:39pm, from the prototype): Reorder levels is a Stock tab of its own, with the same form and data. */
    public function reorderLevels(Request $request, ReorderLevelsPageService $levels): Response
    {
        return Inertia::render('Inventory/ReorderLevels', ['levels' => $levels->page($request->user())]);
    }

    /**
     * Inventory rebuild, Menu 4 (15 Dec 2026): PO receiving. The same receiving forms as Purchase orders, opened on the
     * delivery tabs, with the counts strip; every action returns here.
     */
    public function receiving(Request $request, InventoryOperationsDirectoryService $operations, BranchAccessService $branches, ReceivingLogService $log): Response
    {
        $actor = $request->user();
        $operationDirectory = $operations->directory($actor);
        $activeBranch = $branches->activeBranch($actor);
        abort_unless($activeBranch && $activeBranch->id === $operationDirectory['expectedBranchId'], 404);

        return Inertia::render('Inventory/Receiving', [
            'operations' => $operationDirectory,
            'receiptMemoryContext' => $this->receiptMemoryContext($request, $actor, $activeBranch),
            'counts' => $log->counts($actor),
            'arrivals' => $log->arrivals($actor),
            'unorderedItems' => app(UnorderedItemService::class)->page($actor),
        ]);
    }

    /** Inventory rebuild, Menu 4: the receiving log, read only. */
    public function receivingLog(Request $request, ReceivingLogService $log): Response
    {
        // Owner, 21 Dec 2026 (card A): the prototype's period filter sets the dates.
        $zone = (string) (app(BranchAccessService::class)->activeBranch($request->user())?->timezone ?: config('app.timezone'));
        $period = InventoryReportPeriod::from($request->query(), $zone);

        return Inertia::render('Inventory/ReceivingLog', [
            'log' => $log->page($request->user(), [...$request->only(['page', 'supplier']), ...($period['key'] === 'pick' ? $request->only(['from', 'to']) : ['from' => $period['from'], 'to' => $period['to']])]),
            'period' => $period,
        ]);
    }

    /**
     * Inventory rebuild, Menu 2: Update stock asks "what happened?" and opens the page that records it. It shows only
     * the choices this person may use; each page still checks its own permission.
     */
    public function updateStock(Request $request, InventoryOperationsDirectoryService $operations, BranchAccessService $branches, InventoryDirectoryService $directory): Response
    {
        $actor = $request->user();
        $operationDirectory = $operations->directory($actor);
        $activeBranch = $branches->activeBranch($actor);
        abort_unless($activeBranch && $activeBranch->id === $operationDirectory['expectedBranchId'], 404);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'sku' => ['nullable', 'uuid']]);
        $q = $data['q'] ?? null;

        return Inertia::render('Inventory/UpdateStock', [
            'branchName' => $activeBranch->name,
            'expectedBranchId' => $activeBranch->id,
            'q' => $q === null ? '' : trim($q),
            // Step 1 (owner, 15 Dec 2026): the picked or scanned medicine, with its batches at this branch, so Report an
            // issue opens here; the same Live stock rows and rules (the server says which batch may be reported).
            'medicine' => isset($data['sku']) ? $this->updateStockMedicine($actor, $data['sku'], $directory) : null,
            'waiting' => InventoryOperationsDirectoryService::waitingForActor($operationDirectory),
            'can' => [
                'recordUsage' => $operationDirectory['permissions']['recordUsage'],
                // Slice 6: the Store Admin writes off Central store stock (the write-off page lists only what they may adjust).
                'writeOff' => $operationDirectory['permissions']['writeOff'] || $actor->can(InventoryControlService::CENTRAL_ADJUST_PERMISSION),
                'count' => $operationDirectory['permissions']['count'],
                'report' => $actor->can(DifferenceReportService::PERMISSION),
                // Prototype Stock adjustment (owner, 18 Dec 2026): Stock in from a store request, and Transfer.
                'receive' => $operationDirectory['permissions']['receiveTransfers'],
                'transfer' => $operationDirectory['permissions']['createRequests'] || $operationDirectory['permissions']['dispatchTransfers'],
            ],
        ]);
    }

    /**
     * Run test (owner, 21 Dec 2026, prototype "Stock adjustment" pop-up): what this person may record, by the same rules
     * as Update stock, and with ?sku= the batches of that SKU they may write off. JSON, read only.
     */
    public function stockAdjustment(Request $request, InventoryOperationsDirectoryService $operations, BranchAccessService $branches, GovernedStockService $governed, DispensaryListService $dispensary, SupplierReturnService $returns): JsonResponse
    {
        $actor = $request->user();
        $directory = $operations->directory($actor);
        $branch = $branches->activeBranch($actor);
        abort_unless($branch && $branch->id === $directory['expectedBranchId'], 404);
        $data = $request->validate(['sku' => ['nullable', 'uuid'], 'patient' => ['nullable', 'string', 'max:80']]);
        $permissions = $directory['permissions'];
        $recordReturn = $actor->can('dispensary.update.branch');
        // A direct move between places (InventoryMovementService::transfer); other transfers go through store requests.
        $move = $actor->can('inventory.transfer.branch');
        $batches = isset($data['sku']) ? $governed->adjustableBatches($actor, $branch, $data['sku'], (bool) $permissions['recordUsage'] || $move) : [];
        // Returned by patient (owner pick A, 21 Dec): the completed cases of the last 90 days that match, to open one and record the return.
        $cases = $recordReturn && mb_strlen(trim($data['patient'] ?? '')) >= 2
            ? array_map(fn (array $row): array => array_intersect_key($row, array_flip(['publicId', 'patientName', 'patientNumber', 'visitNumber', 'completedOn', 'medicineCount', 'caseUrl'])),
                $dispensary->page($actor, DispensaryListService::TAB_DONE, 1, $data['patient'])['rows'])
            : [];

        return response()->json([
            'branchId' => $branch->id,
            'branchName' => $branch->name,
            'can' => [
                'recordUsage' => $permissions['recordUsage'],
                'writeOff' => $permissions['writeOff'] || $actor->can(InventoryControlService::CENTRAL_ADJUST_PERMISSION),
                'count' => $permissions['count'],
                'receive' => $permissions['receiveTransfers'],
                'receiveOrders' => $actor->can('inventory.receiving.branch'),
                'returns' => $actor->can('inventory.supplier_returns.request.branch'),
                'recordReturn' => $recordReturn,
                'transfer' => $permissions['createRequests'] || $permissions['dispatchTransfers'] || $move,
                'move' => $move,
            ],
            'batches' => $batches,
            // Returned to supplier from the pop-up: each batch's newest returnable receipt lot at this branch.
            'returnLots' => (object) $returns->returnLotsForBatches($actor, $branch, array_values(array_unique(array_column($batches, 'batchId')))),
            // Transfer from the pop-up: the places stock may move to (this branch's locations; the Central store for those allowed).
            'locations' => $move ? InventoryLocation::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)
                ->where(fn ($q) => $q->where('branch_id', $branch->id)->when($actor->hasRole('ca_supervisor') && $actor->can('inventory.transfer.organisation'), fn ($w) => $w->orWhereNull('branch_id')))
                ->orderByRaw('branch_id IS NULL')->orderBy('name')->get(['public_id', 'name', 'branch_id'])
                ->map(fn (InventoryLocation $l): array => ['publicId' => (string) $l->public_id, 'name' => (string) $l->name, 'central' => $l->branch_id === null])->values()->all() : [],
            'cases' => $cases,
        ]);
    }

    /** Menu 2: a usable-quantity read for the stock request form's source; JSON, read only, the service decides who sees it. */
    public function transferSourceStock(Request $request, TransferSourceStockService $stock): JsonResponse
    {
        $data = $request->validate(['location' => ['required', 'uuid'], 'sku' => ['required', 'uuid']]);

        return response()->json($stock->free($request->user(), $data['location'], $data['sku']));
    }

    /** @return array<string, mixed>|null */
    private function updateStockMedicine(User $actor, string $skuPublicId, InventoryDirectoryService $directory): ?array
    {
        $sku = InventorySku::query()->where('organisation_id', $actor->organisation_id)->where('public_id', $skuPublicId)->first();
        if ($sku === null) {
            return null;
        }
        $code = (string) $sku->sku_code;
        $found = $directory->directory($actor, ['tab' => 'stock', 'search' => $code, 'location' => null, 'status' => null, 'movement_type' => null,
            'date_from' => null, 'date_to' => null, 'batch' => null, 'page' => 1]);
        $group = [];
        foreach (is_array($found['groups'] ?? null) ? $found['groups'] : [] as $candidate) {
            if (is_array($candidate) && ($candidate['skuCode'] ?? null) === $code) {
                $group = $candidate;
            }
        }
        $rows = [];
        foreach (is_array($found['data'] ?? null) ? $found['data'] : [] as $row) {
            if (is_array($row) && ($row['skuCode'] ?? null) === $code) {
                $rows[] = $row;
            }
        }

        return [
            'publicId' => $skuPublicId,
            'code' => $code,
            'name' => $group['medicineName'] ?? $group['itemName'] ?? $sku->item?->generic_name,
            'unit' => (string) $sku->stock_unit,
            'onHand' => $group['quantity'] ?? '0.000',
            'rows' => $rows,
        ];
    }

    /** @return array<string, mixed> */
    private function referenceData(User $actor, Branch $activeBranch): array
    {
        $picker = app(InventoryPickerService::class);

        return [
            'canManage' => $actor->can(InventoryReferenceAdministrationService::PERMISSION),
            // STK-28: both Inventory homes link "Stock value and cost" for its holders only (the Director).
            'canImportOpening' => OpeningImportService::visible($actor),
            'canFillCosts' => HandCostPageService::visible($actor),
            'canViewStockValue' => $actor->can(StockValuationReportService::PERMISSION),
            // STK-44: the "Medicine sales" link, for its holders only (the Director and Finance Officer).
            'canViewMedicineSales' => $actor->can(MedicineSalesReportService::PERMISSION),
            'expectedBranchId' => $activeBranch->id,
            'items' => $picker->choices($actor, $activeBranch, 'items'),
            'skus' => $picker->choices($actor, $activeBranch, 'skus'),
            'locations' => $picker->choices($actor, $activeBranch, 'locations'),
            'medicines' => $picker->choices($actor, $activeBranch, 'medicines'),
            'branches' => $picker->choices($actor, $activeBranch, 'branches'),
        ];
    }

    public function picker(Request $request, InventoryPickerService $picker): JsonResponse
    {
        return response()->json($picker->search($request->user(), $request->all()))->header('Cache-Control', 'private, no-store');
    }

    /** @return array{version:2,organisationPublicId:string,actorPublicId:string,sessionNonce:string,branchPublicId:string} */
    private function receiptMemoryContext(Request $request, User $actor, Branch $branch): array
    {
        $historyEpoch = HandleInertiaRequests::currentAuthenticationHistoryEpoch($request);
        abort_unless($historyEpoch !== null, 500);
        $nonce = self::currentReceiptSessionNonce($request, $actor)
            ?? Str::lower((string) Str::uuid());

        $request->session()->put(self::RECEIPT_SESSION_SCOPE_KEY, [
            'actor_id' => $actor->id,
            'authentication_history_epoch' => $historyEpoch,
            'nonce' => $nonce,
        ]);

        return [
            'version' => 2,
            'organisationPublicId' => $this->receiptScopeIdentity('organisation', $actor->organisation_id),
            'actorPublicId' => $this->receiptScopeIdentity('actor', $actor->id),
            'sessionNonce' => $nonce,
            'branchPublicId' => $this->receiptScopeIdentity('branch', $branch->id),
        ];
    }

    public static function currentReceiptSessionNonce(Request $request, User $actor): ?string
    {
        $stored = $request->session()->get(self::RECEIPT_SESSION_SCOPE_KEY);
        $historyEpoch = HandleInertiaRequests::currentAuthenticationHistoryEpoch($request);

        return is_array($stored)
            && ($stored['actor_id'] ?? null) === $actor->id
            && $historyEpoch !== null
            && is_string($stored['authentication_history_epoch'] ?? null)
            && hash_equals($historyEpoch, Str::lower($stored['authentication_history_epoch']))
            && is_string($stored['nonce'] ?? null)
            && Str::isUuid($stored['nonce'])
                ? Str::lower($stored['nonce'])
                : null;
    }

    private function receiptScopeIdentity(string $kind, int $id): string
    {
        $applicationKey = config('app.key');
        abort_unless(is_string($applicationKey) && $applicationKey !== '', 500);

        return hash_hmac('sha256', self::RECEIPT_SCOPE_PURPOSE.':'.$kind.':'.$id, $applicationKey);
    }
}
