<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\CentralStoreService;
use App\Domain\Organisation\Inventory\Services\DifferenceReportService;
use App\Domain\Organisation\Inventory\Services\InventoryDirectoryService;
use App\Domain\Organisation\Inventory\Services\InventoryOperationsDirectoryService;
use App\Domain\Organisation\Inventory\Services\InventoryPickerService;
use App\Domain\Organisation\Inventory\Services\InventoryReferenceAdministrationService;
use App\Domain\Organisation\Inventory\Services\MedicineSalesReportService;
use App\Domain\Organisation\Inventory\Services\ReceivingReviewService;
use App\Domain\Organisation\Inventory\Services\StockValuationReportService;
use App\Domain\Organisation\Models\Branch;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    private const RECEIPT_SESSION_SCOPE_KEY = 'inventory.receipts.session_scope.v3';

    private const RECEIPT_SCOPE_PURPOSE = 'kpone.inventory.receipts.remember.v2';

    public function __invoke(Request $request, InventoryDirectoryService $directory, InventoryOperationsDirectoryService $operations, BranchAccessService $branches): Response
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

        $filters = [
            'tab' => $data['tab'] ?? 'stock',
            'search' => isset($data['search']) ? trim($data['search']) : null,
            'location' => $data['location'] ?? null,
            'status' => $data['status'] ?? null,
            'movement_type' => $data['movement_type'] ?? null,
            'date_from' => $data['date_from'] ?? null,
            'date_to' => $data['date_to'] ?? null,
            'batch' => isset($data['batch']) ? trim($data['batch']) : null,
            'page' => (int) ($data['page'] ?? 1),
        ];

        $actor = $request->user();
        $operationDirectory = $operations->directory($actor);
        $activeBranch = $branches->activeBranch($actor);
        abort_unless($activeBranch && $activeBranch->id === $operationDirectory['expectedBranchId'], 404);

        return Inertia::render('Inventory/Index', [
            'receiving' => Inertia::optional(fn () => app(ReceivingReviewService::class)->page($actor, $request->query())),
            'inventory' => $directory->directory($actor, $filters),
            'operations' => $operationDirectory,
            'receiptMemoryContext' => $this->receiptMemoryContext($request, $actor, $activeBranch),
            'referenceData' => $this->referenceData($actor, $activeBranch),
            // STK-45: Report a difference and "My reports", for P10 holders only.
            'differences' => $actor->can(DifferenceReportService::PERMISSION) ? ['canReport' => true, 'expectedBranchId' => $activeBranch->id, 'myReports' => app(DifferenceReportService::class)->myReports($actor)] : ['canReport' => false],
            // STK-60: the store's request day for the off-day warning on the stock request form. Null for anyone who cannot
            // start a stock request, or when there is no store.
            'storeDay' => app(CentralStoreService::class)->requestFormContext($actor, $activeBranch),
            // STK-47: the Central store link, for warehouse holders and (read only) the Director.
            'canViewCentralStore' => app(CentralStoreService::class)->canView($actor),
            // STK-60: the request-day reminders (owner decision 1 Dec 2026: the branch version and the store version).
            'storeReminders' => app(CentralStoreService::class)->remindersFor($actor),
        ]);
    }

    /** @return array<string, mixed> */
    private function referenceData(User $actor, Branch $activeBranch): array
    {
        $picker = app(InventoryPickerService::class);

        return [
            'canManage' => $actor->can(InventoryReferenceAdministrationService::PERMISSION),
            // STK-28: both Inventory homes link "Stock value and cost" for its holders only (the Director).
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
