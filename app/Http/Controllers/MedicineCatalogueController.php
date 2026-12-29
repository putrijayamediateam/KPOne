<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Clinical\Services\MedicineAdministrationService;
use App\Domain\Clinical\Services\MedicineOptionSettingsService;
use App\Domain\Clinical\Services\UnifiedCatalogueSetupService;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\InventorySku;
use App\Domain\Organisation\Inventory\Models\InventorySupplier;
use App\Domain\Organisation\Inventory\Models\MedicineCatalogueInventorySku;
use App\Domain\Organisation\Inventory\Services\InventoryReferenceAdministrationService;
use App\Domain\Organisation\Inventory\Services\WeightedAverageCostService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Services\CurrentCatalogueTariffReader;
use App\Domain\Visit\Billing\Services\ItemPriceService;
use App\Domain\Visit\Billing\Services\PricingReferenceAdministrationService;
use App\Domain\Visit\Models\Panel;
use App\Http\Requests\MedicineCatalogueStoreRequest;
use App\Http\Requests\MedicineCatalogueUpdateRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MedicineCatalogueController extends Controller
{
    public function index(Request $request, BranchAccessService $branches, CurrentCatalogueTariffReader $tariffs, ItemPriceService $prices): Response
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'attention' => ['nullable', 'boolean'],
            'selected' => ['nullable', 'string', 'max:40'],
        ]);
        $actor = $request->user();

        $query = MedicineCatalogueItem::query()
            ->where('organisation_id', $actor->organisation_id);
        if (filled($data['search'] ?? null)) {
            $needle = trim($data['search']);
            $query->where(function ($inner) use ($needle): void {
                $inner->whereRaw('LOWER(code) LIKE ?', ['%'.strtolower($needle).'%'])
                    ->orWhereRaw('LOWER(display_name) LIKE ?', ['%'.strtolower($needle).'%']);
            });
        }
        if (($data['status'] ?? null) === 'active') {
            $query->where('is_active', true);
        } elseif (($data['status'] ?? null) === 'inactive') {
            $query->where('is_active', false);
        }

        $toCheck = array_map(fn (string $key): int => (int) Str::after($key, ':'), $prices->attention($actor, 'medicine'));
        if ($data['attention'] ?? false) {
            $query->whereIn('id', $toCheck);
        }

        // `?selected=` opens the page of the list that holds the item, as the search and the price links do.
        $selected = isset($data['page']) || ! Str::isUuid($data['selected'] ?? null) ? null : (clone $query)->where('public_id', $data['selected'])->first(['id', 'display_name']);
        $page = $selected === null ? (int) ($data['page'] ?? 1) : intdiv((clone $query)->where(fn ($q) => $q->where('display_name', '<', $selected->display_name)
            ->orWhere(fn ($same) => $same->where('display_name', $selected->display_name)->where('id', '<', $selected->id)))->count(), 25) + 1;
        $paginator = $query->orderBy('display_name')->orderBy('id')->paginate(25, page: $page);
        $medicineRows = $paginator->getCollection();
        $catalogueTariffs = $tariffs->forMedicines(
            $actor,
            array_values($medicineRows->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()),
        );

        $stock = $this->stockFor($actor, $branches, array_values($medicineRows->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()));

        $branch = $branches->activeBranch($actor);
        $cards = $branch === null ? [] : $prices->cards($actor, $branch, $medicineRows->toBase(), $this->averageCosts($actor, $branch, $medicineRows->toBase()));

        // Read only: whole-catalogue counts for the summary strip, independent of the search and status filters.
        $counts = MedicineCatalogueItem::query()->where('organisation_id', $actor->organisation_id)
            ->selectRaw('COUNT(*) AS total, COUNT(*) FILTER (WHERE is_active) AS active, COUNT(*) FILTER (WHERE is_controlled) AS controlled')->first();

        return Inertia::render('Medicine/Index', [
            // Prototype parity (24 Dec 2026): the prescribing lists, read-only on the product card.
            'prescribingOptions' => app(MedicineOptionSettingsService::class)->summary($request->user()),
            'counts' => [
                'all' => (int) ($counts->total ?? 0),
                'active' => (int) ($counts->active ?? 0),
                'inactive' => (int) ($counts->total ?? 0) - (int) ($counts->active ?? 0),
                'controlled' => (int) ($counts->controlled ?? 0),
            ],
            'medicines' => [
                'data' => $medicineRows->map(fn (MedicineCatalogueItem $medicine): array => [
                    'publicId' => $medicine->public_id,
                    'code' => $medicine->code,
                    'displayName' => $medicine->display_name,
                    'strengthText' => $medicine->strength_text,
                    'dosageForm' => $medicine->dosage_form,
                    'orderUnit' => $medicine->order_unit,
                    'genericName' => $medicine->generic_name,
                    'category' => $medicine->category,
                    'groupName' => $medicine->group_name,
                    'defaultDosageAmount' => $medicine->default_dosage_amount,
                    'defaultDosageUnit' => $medicine->default_dosage_unit,
                    'defaultInstruction' => $medicine->default_instruction,
                    'defaultPrecaution' => $medicine->default_precaution,
                    'defaultFrequency' => $medicine->default_frequency,
                    'defaultDuration' => $medicine->default_duration,
                    'defaultIndication' => $medicine->default_indication,
                    'usualQuantity' => $medicine->usual_quantity,
                    'selfPayAmountRm' => $catalogueTariffs[$medicine->id]['selfPayAmountRm'] ?? null,
                    'isActive' => $medicine->is_active,
                    'isControlled' => (bool) $medicine->is_controlled,
                    'allergyGroups' => $medicine->allergyGroupList(),
                    'allergyAliases' => $medicine->allergyAliasList(),
                    'stock' => $stock[$medicine->id] ?? null,
                    'prices' => $cards[ItemPriceService::sourceKey($medicine)] ?? null,
                ])->values(),
                'total' => $paginator->total(),
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
            ],
            'filters' => [
                'search' => $data['search'] ?? '',
                'status' => $data['status'] ?? '',
                'attention' => (bool) ($data['attention'] ?? false),
            ],
            'attention' => count($toCheck),
            'canEditItem' => $actor->can(MedicineAdministrationService::PERMISSION),
            'setup' => $this->setupOptions($request->user(), $branches),
        ]);
    }

    /**
     * Owner, 18 Dec 2026 (prototype parity): the selected product shows its SKU code and its batches with stock at the
     * active branch (the prototype's SKU rows: code, expiry, batch, on hand). Read only; null without stock view.
     *
     * @param  list<int>  $medicineIds
     * @return array<int, array{skuCode: string, unit: string, pack: string|null, batches: list<array{batch: string, expiry: string, held: bool, quantity: float}>}>
     */
    private function stockFor(User $actor, BranchAccessService $branches, array $medicineIds): array
    {
        $branch = $branches->activeBranch($actor);
        if ($medicineIds === [] || $branch === null || ! $actor->can('inventory.view.branch')) {
            return [];
        }
        $organisationId = (int) $actor->organisation_id;
        $skus = DB::table('medicine_catalogue_inventory_skus as m')
            ->join('inventory_skus as s', fn ($join) => $join->on('s.id', '=', 'm.inventory_sku_id')->on('s.organisation_id', '=', 'm.organisation_id'))
            ->where('m.organisation_id', $organisationId)->where('m.is_active', true)->whereIn('m.medicine_catalogue_item_id', $medicineIds)
            ->get(['m.medicine_catalogue_item_id as medicine', 's.id', 's.sku_code', 's.stock_unit', 's.pack_size', 's.purchase_unit']);
        $locationIds = DB::table('inventory_locations')->where('organisation_id', $organisationId)->where('branch_id', $branch->id)
            ->where('type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)->pluck('id')->all();
        $balances = $skus->isEmpty() || $locationIds === [] ? collect() : DB::table('inventory_stock_balances as b')
            ->join('inventory_batches as batch', fn ($join) => $join->on('batch.id', '=', 'b.inventory_batch_id')->on('batch.organisation_id', '=', 'b.organisation_id'))
            ->where('b.organisation_id', $organisationId)->whereIn('b.inventory_location_id', $locationIds)->where('b.quantity', '>', 0)
            ->whereIn('b.inventory_sku_id', $skus->pluck('id')->all())
            ->groupBy('b.inventory_sku_id', 'batch.id', 'batch.batch_number', 'batch.expiry_date', 'batch.status')
            ->orderBy('batch.expiry_date')->orderBy('batch.batch_number')
            ->selectRaw('b.inventory_sku_id as sku, batch.batch_number, batch.expiry_date::text as expiry, batch.status, SUM(b.quantity)::float as quantity')
            ->get()->groupBy('sku');

        $stock = [];
        foreach ($skus as $sku) {
            $stock[(int) $sku->medicine] = [
                'skuCode' => (string) $sku->sku_code,
                'unit' => (string) $sku->stock_unit,
                // Run test (owner, 21 Dec 2026): the prototype's header line "box of 100 tablets".
                'pack' => ($size = rtrim(rtrim((string) $sku->pack_size, '0'), '.')) === '1' ? null
                    : "{$sku->purchase_unit} of {$size} ".Str::plural((string) $sku->stock_unit, 2),
                'batches' => $balances->get($sku->id, collect())->map(fn ($row): array => [
                    'batch' => (string) $row->batch_number,
                    'expiry' => (string) $row->expiry,
                    'held' => $row->status !== 'available',
                    'quantity' => round((float) $row->quantity, 3),
                ])->values()->all(),
            ];
        }

        return $stock;
    }

    /**
     * Owner, 28 Dec 2026: the average cost of stock received at the active branch, shown beside the typed cost price as a
     * check to everyone who types it. Only where the stock unit is the unit the price is for.
     *
     * @param  Collection<int, MedicineCatalogueItem>  $medicines
     * @return array<int, int|null> thousandths of a sen by medicine id
     */
    private function averageCosts(User $actor, Branch $branch, Collection $medicines): array
    {
        if ($medicines->isEmpty() || ! $actor->can(ItemPriceService::PERMISSION)) {
            return [];
        }
        $units = $medicines->pluck('order_unit', 'id');
        $medicineOf = DB::table('medicine_catalogue_inventory_skus as m')->join('inventory_skus as s', 's.id', '=', 'm.inventory_sku_id')
            ->where('m.organisation_id', $actor->organisation_id)->where('m.is_active', true)->whereIn('m.medicine_catalogue_item_id', $units->keys())
            ->get(['s.id', 's.stock_unit', 'm.medicine_catalogue_item_id as medicine'])
            ->filter(fn ($sku): bool => $sku->stock_unit === $units[$sku->medicine])->pluck('medicine', 'id');
        $average = [];
        if ($medicineOf->isNotEmpty()) {
            foreach (app(WeightedAverageCostService::class)->replay((int) $actor->organisation_id, null, array_values($medicineOf->keys()->map(fn ($id): int => (int) $id)->all()))['positions'] as $position) {
                if ((int) $position['branch_key'] === (int) $branch->id) {
                    $average[(int) $medicineOf[$position['sku_id']]] = WeightedAverageCostService::average($position);
                }
            }
        }

        return $average;
    }

    /** @return array<string, mixed> */
    private function setupOptions(User $actor, BranchAccessService $branches): array
    {
        $availableBranches = $branches->availableBranches($actor);
        $canManageInventory = $actor->can(InventoryReferenceAdministrationService::PERMISSION);

        return [
            'canManageInventory' => $canManageInventory,
            'canViewSkus' => $actor->canAny(['inventory.view.branch', InventoryReferenceAdministrationService::EDIT_SKU]),
            'canEditSkus' => $actor->can(InventoryReferenceAdministrationService::EDIT_SKU),
            'canManageSupplier' => $actor->can('inventory.suppliers.manage.organisation'),
            'canPublishPrices' => $actor->can('prices.publish.organisation'),
            'canManagePrices' => $actor->can(PricingReferenceAdministrationService::PERMISSION),
            'canReceiveStock' => $actor->can('inventory.opening_balance.branch'),
            'activeBranchId' => $branches->activeBranch($actor)?->id,
            'branches' => $availableBranches->map(fn ($branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
            ])->values(),
            'locations' => $canManageInventory
                ? InventoryLocation::query()->where('organisation_id', $actor->organisation_id)
                    ->where('is_active', true)
                    ->where(fn ($query) => $query->whereNull('branch_id')->orWhereIn('branch_id', $availableBranches->pluck('id')))
                    ->orderBy('name')->limit(100)->get()
                    ->map(fn (InventoryLocation $location): array => [
                        'publicId' => $location->public_id,
                        'name' => $location->name,
                        'branchId' => $location->branch_id,
                        'type' => $location->type,
                    ])->values()
                : [],
            'suppliers' => $actor->can('inventory.suppliers.manage.organisation')
                ? InventorySupplier::query()->where('organisation_id', $actor->organisation_id)
                    ->where('is_active', true)->orderBy('name')->limit(100)->get()
                    ->map(fn (InventorySupplier $supplier): array => [
                        'publicId' => $supplier->public_id,
                        'code' => $supplier->code,
                        'name' => $supplier->name,
                    ])->values()
                : [],
            'panels' => Panel::query()->where('organisation_id', $actor->organisation_id)
                ->where('is_active', true)->orderBy('name')->limit(100)->get()
                ->map(fn (Panel $panel): array => [
                    'id' => $panel->id,
                    'name' => $panel->name,
                ])->values(),
        ];
    }

    public function searchInventorySkus(Request $request): JsonResponse
    {
        $data = $request->validate(['query' => ['nullable', 'string', 'max:100']]);
        $actor = $request->user();
        abort_unless($actor->can(InventoryReferenceAdministrationService::PERMISSION), 403);

        $query = InventorySku::query()
            ->where('inventory_skus.organisation_id', $actor->organisation_id)
            ->where('inventory_skus.is_active', true)
            ->with('item');
        if (filled($data['query'] ?? null)) {
            $needle = '%'.mb_strtolower(trim($data['query'])).'%';
            $query->where(function ($builder) use ($needle): void {
                $builder->whereRaw('LOWER(inventory_skus.sku_code) LIKE ?', [$needle])
                    ->orWhereHas('item', fn ($itemQuery) => $itemQuery->whereRaw('LOWER(generic_name) LIKE ?', [$needle]));
            });
        }

        return response()->json(['data' => $query->orderBy('inventory_skus.sku_code')->limit(50)->get()
            ->map(fn (InventorySku $sku): array => [
                'value' => $sku->public_id,
                'label' => $sku->sku_code.' · '.$sku->item->generic_name,
            ])->values()]);
    }

    public function editSetup(Request $request, MedicineCatalogueItem $medicine): JsonResponse
    {
        $actor = $request->user();
        abort_unless($medicine->organisation_id === $actor->organisation_id, 404);

        $mapping = MedicineCatalogueInventorySku::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('medicine_catalogue_item_id', $medicine->id)
            ->where('is_active', true)
            ->with('sku.item')
            ->first();
        $sku = $mapping?->sku;

        return response()->json([
            'medicine' => [
                'code' => $medicine->code,
                'display_name' => $medicine->display_name,
                'strength_text' => $medicine->strength_text ?? '',
                'dosage_form' => $medicine->dosage_form ?? '',
                'order_unit' => $medicine->order_unit,
                'generic_name' => $medicine->generic_name ?? '',
                'category' => $medicine->category ?? '',
                'group_name' => $medicine->group_name ?? '',
                'default_dosage_amount' => $medicine->default_dosage_amount ?? '',
                'default_dosage_unit' => $medicine->default_dosage_unit ?? '',
                'default_instruction' => $medicine->default_instruction ?? '',
                'default_precaution' => $medicine->default_precaution ?? '',
                'default_frequency' => $medicine->default_frequency ?? '',
                'default_duration' => $medicine->default_duration ?? '',
                'default_indication' => $medicine->default_indication ?? '',
                'usual_quantity' => $medicine->usual_quantity ?? '',
            ],
            'sku' => $sku === null ? null : [
                'public_id' => $sku->public_id,
                'sku_code' => $sku->sku_code,
                'barcode' => $sku->barcode ?? '',
                'pack_size' => $sku->pack_size,
                'purchase_unit' => $sku->purchase_unit,
                'stock_unit' => $sku->stock_unit,
                'dispensing_unit' => $sku->dispensing_unit,
                'unit_conversion' => $sku->unit_conversion,
                'storage_type' => $sku->storage_type,
                'minimum_temperature' => $sku->minimum_temperature,
                'maximum_temperature' => $sku->maximum_temperature,
                'cold_chain_required' => $sku->cold_chain_required,
                'do_not_freeze' => $sku->do_not_freeze,
                'protect_from_light' => $sku->protect_from_light,
                'batch_tracking_required' => $sku->batch_tracking_required,
                'expiry_tracking_required' => $sku->expiry_tracking_required,
                'route' => $sku->item->route ?? '',
                'manufacturer' => $sku->item->manufacturer ?? '',
                'mal_number' => $sku->item->mal_number ?? '',
                'generic_name' => $sku->item->generic_name,
            ],
        ]);
    }

    public function store(MedicineCatalogueStoreRequest $request, UnifiedCatalogueSetupService $service): RedirectResponse
    {
        $medicine = $service->createMedicine($request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Medicine created.')]);

        // Run test (owner, 21 Dec 2026): like the prototype, the list opens on the new medicine.
        Inertia::flash('selectedMedicine', $medicine->public_id);

        return to_route('medicines.index');
    }

    public function update(MedicineCatalogueUpdateRequest $request, MedicineCatalogueItem $medicine, UnifiedCatalogueSetupService $service): RedirectResponse
    {
        $service->updateMedicine($request->user(), $medicine, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Medicine updated.')]);

        return to_route('medicines.index');
    }

    public function activate(Request $request, MedicineCatalogueItem $medicine, MedicineAdministrationService $service): RedirectResponse
    {
        $service->activate($request->user(), $medicine);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Medicine reactivated.')]);

        return to_route('medicines.index');
    }

    /** DSP-3: mark or unmark a medicine as controlled. */
    public function controlled(Request $request, MedicineCatalogueItem $medicine, MedicineAdministrationService $service): RedirectResponse
    {
        $data = $request->validate(['is_controlled' => ['required', 'boolean'], 'expected_is_controlled' => ['required', 'boolean']]);
        try {
            $service->setControlled($request->user(), $medicine, (bool) $data['is_controlled'], (bool) $data['expected_is_controlled']);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('medicines.index'));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $data['is_controlled'] ? __('Marked as a controlled medicine.') : __('Controlled medicine mark removed.')]);

        return to_route('medicines.index');
    }

    /** DSP-1b: save the drug groups the allergy warning matches against. */
    public function allergyGroups(Request $request, MedicineCatalogueItem $medicine, MedicineAdministrationService $service): RedirectResponse
    {
        $data = $request->validate([
            'allergy_groups' => ['present', 'array', 'max:20'], 'allergy_groups.*' => ['nullable', 'string', 'max:200'],
            'expected_allergy_groups' => ['present', 'array', 'max:20'], 'expected_allergy_groups.*' => ['string', 'max:200'],
        ]);
        try {
            $service->setAllergyGroups($request->user(), $medicine, $data['allergy_groups'], $data['expected_allergy_groups']);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('medicines.index'));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Drug groups saved.')]);

        return to_route('medicines.index');
    }

    /** DSP-1c: save the other names (brand names, misspellings) the allergy warning matches against. */
    public function allergyAliases(Request $request, MedicineCatalogueItem $medicine, MedicineAdministrationService $service): RedirectResponse
    {
        $data = $request->validate([
            'allergy_aliases' => ['present', 'array', 'max:20'], 'allergy_aliases.*' => ['nullable', 'string', 'max:200'],
            'expected_allergy_aliases' => ['present', 'array', 'max:20'], 'expected_allergy_aliases.*' => ['string', 'max:200'],
        ]);
        try {
            $service->setAllergyAliases($request->user(), $medicine, $data['allergy_aliases'], $data['expected_allergy_aliases']);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('medicines.index'));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Other names saved.')]);

        return to_route('medicines.index');
    }

    public function deactivate(Request $request, MedicineCatalogueItem $medicine, MedicineAdministrationService $service): RedirectResponse
    {
        $service->deactivate($request->user(), $medicine);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Medicine deactivated.')]);

        return to_route('medicines.index');
    }
}
