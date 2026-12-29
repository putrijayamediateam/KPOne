<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Services\ClinicalServiceCatalogueAdministrationService;
use App\Domain\Clinical\Services\ClinicalServiceCategories;
use App\Domain\Clinical\Services\MedicineOptionSettingsService;
use App\Domain\Clinical\Services\UnifiedCatalogueSetupService;
use App\Domain\Visit\Billing\Services\CurrentCatalogueTariffReader;
use App\Domain\Visit\Billing\Services\ItemPriceService;
use App\Domain\Visit\Billing\Services\PricingReferenceAdministrationService;
use App\Domain\Visit\Models\Panel;
use App\Http\Requests\ClinicalServiceCatalogueStoreRequest;
use App\Http\Requests\ClinicalServiceCatalogueUpdateRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClinicalServiceCatalogueController extends Controller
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

        $query = ClinicalServiceCatalogueItem::query()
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

        $toCheck = $prices->attention($actor, 'service');
        if ($data['attention'] ?? false) {
            $query->whereIn('id', array_map(fn (string $key): int => (int) Str::after($key, ':'), array_diff($toCheck, ['consultation'])));
        }

        // `?selected=` opens the page of the list that holds the item, as the search and the price links do.
        $selected = isset($data['page']) || ! Str::isUuid($data['selected'] ?? null) ? null : (clone $query)->where('public_id', $data['selected'])->first(['id', 'display_name']);
        $page = $selected === null ? (int) ($data['page'] ?? 1) : intdiv((clone $query)->where(fn ($q) => $q->where('display_name', '<', $selected->display_name)
            ->orWhere(fn ($same) => $same->where('display_name', $selected->display_name)->where('id', '<', $selected->id)))->count(), 25) + 1;
        $paginator = $query->orderBy('display_name')->orderBy('id')->paginate(25, page: $page);
        $serviceRows = $paginator->getCollection();
        $catalogueTariffs = $tariffs->forClinicalServices(
            $actor,
            array_values($serviceRows->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()),
        );

        $branch = $branches->activeBranch($actor);
        $cards = $branch === null ? [] : $prices->cards($actor, $branch, collect([...$serviceRows->all(), null]));
        $needle = mb_strtolower(trim($data['search'] ?? ''));
        $showConsultation = isset($cards['consultation']) && $paginator->currentPage() === 1 && ($data['status'] ?? null) !== 'inactive'
            && (! ($data['attention'] ?? false) || in_array('consultation', $toCheck, true))
            && ($needle === '' || str_contains(mb_strtolower('consultation '.$cards['consultation']['name']), $needle));

        // Read only: whole-catalogue counts for the summary strip, independent of the search and status filters.
        $counts = ClinicalServiceCatalogueItem::query()->where('organisation_id', $actor->organisation_id)
            ->selectRaw('COUNT(*) AS total, COUNT(*) FILTER (WHERE is_active) AS active')->first();

        return Inertia::render('ClinicalService/Index', [
            // Prototype parity (24 Dec 2026): the prescribing lists, read-only on the product card.
            'prescribingOptions' => app(MedicineOptionSettingsService::class)->summary($request->user()),
            'counts' => [
                'all' => (int) ($counts->total ?? 0),
                'active' => (int) ($counts->active ?? 0),
                'inactive' => (int) ($counts->total ?? 0) - (int) ($counts->active ?? 0),
            ],
            // Owner, 28 Dec 2026: the consultation fee is the first row of the Service list, on its first page.
            'consultation' => $showConsultation ? $cards['consultation'] : null,
            'services' => [
                'data' => $serviceRows->map(fn (ClinicalServiceCatalogueItem $service): array => [
                    'publicId' => $service->public_id,
                    'code' => $service->code,
                    'displayName' => $service->display_name,
                    'orderUnit' => $service->order_unit,
                    'category' => $service->category,
                    'selfPayAmountRm' => $catalogueTariffs[$service->id]['selfPayAmountRm'] ?? null,
                    'isActive' => $service->is_active,
                    'prices' => $cards[ItemPriceService::sourceKey($service)] ?? null,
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
            'canEditItem' => $actor->can(ClinicalServiceCatalogueAdministrationService::PERMISSION),
            'setup' => [
                'canManagePrices' => $actor->can(PricingReferenceAdministrationService::PERMISSION),
                'canPublishPrices' => $actor->can('prices.publish.organisation'),
                // CAT-11: the fixed category names a new service or a changed category must use.
                'serviceCategories' => ClinicalServiceCategories::NAMES,
                'activeBranchId' => $branches->activeBranch($actor)?->id,
                'branches' => $branches->availableBranches($actor)->map(fn ($branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                ])->values(),
                'panels' => Panel::query()->where('organisation_id', $actor->organisation_id)
                    ->where('is_active', true)->orderBy('name')->limit(100)->get()
                    ->map(fn (Panel $panel): array => [
                        'id' => $panel->id,
                        'name' => $panel->name,
                    ])->values(),
            ],
        ]);
    }

    public function store(ClinicalServiceCatalogueStoreRequest $request, UnifiedCatalogueSetupService $service): RedirectResponse
    {
        $service->createClinicalService($request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Clinical service created.')]);

        return to_route('clinical-services.index');
    }

    public function editSetup(Request $request, ClinicalServiceCatalogueItem $clinicalService): JsonResponse
    {
        $actor = $request->user();
        abort_unless($clinicalService->organisation_id === $actor->organisation_id, 404);

        return response()->json([
            'service' => [
                'code' => $clinicalService->code,
                'display_name' => $clinicalService->display_name,
                'order_unit' => $clinicalService->order_unit,
                'category' => $clinicalService->category ?? '',
            ],
        ]);
    }

    public function update(ClinicalServiceCatalogueUpdateRequest $request, ClinicalServiceCatalogueItem $clinicalService, UnifiedCatalogueSetupService $service): RedirectResponse
    {
        $service->updateClinicalService($request->user(), $clinicalService, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Clinical service updated.')]);

        return to_route('clinical-services.index');
    }

    public function activate(Request $request, ClinicalServiceCatalogueItem $clinicalService, ClinicalServiceCatalogueAdministrationService $service): RedirectResponse
    {
        $service->activate($request->user(), $clinicalService);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Clinical service reactivated.')]);

        return to_route('clinical-services.index');
    }

    public function deactivate(Request $request, ClinicalServiceCatalogueItem $clinicalService, ClinicalServiceCatalogueAdministrationService $service): RedirectResponse
    {
        $service->deactivate($request->user(), $clinicalService);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Clinical service deactivated.')]);

        return to_route('clinical-services.index');
    }
}
