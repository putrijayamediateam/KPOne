<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 18 Dec 2026 (3:39pm, from the prototype): the Reorder levels tab. One row per medicine that has stock or a level,
 * one cell per place (branch or Central store) with OK, Below or Out and "level X · has Y". Changing a level uses the
 * existing reorder level save (InventoryControlService::setReorderLevel), one stock location at a time, so only the
 * locations this person may save are offered: their active branch's, and the Central store's for warehouse holders.
 */
final class ReorderLevelsPageService
{
    /** shortcut: at most this many medicines; add paging if the list grows past it. */
    public const LIMIT = 600;

    public function __construct(private BranchAccessService $branches) {}

    /** @return array<string, mixed> */
    public function page(User $actor): array
    {
        abort_unless($actor->is_active && $actor->can('inventory.view.branch'), 403);
        $active = $this->branches->activeBranch($actor);
        abort_unless($active instanceof Branch && $active->organisation_id === $actor->organisation_id, 404);
        $organisationId = (int) $actor->organisation_id;
        $wide = $actor->can(InventoryDirectoryService::ALL_BRANCHES_PERMISSION);
        $canEdit = $actor->can(InventoryControlService::REORDER_PERMISSION);
        $warehouse = $actor->can(InventoryControlService::WAREHOUSE_PERMISSION);

        $places = [];
        if ($wide) {
            $places['central'] = 'Central store';
            foreach (DB::table('branches')->where('organisation_id', $organisationId)->where('is_active', true)->orderBy('name')->get(['id', 'name']) as $branch) {
                $places['b'.$branch->id] = (string) $branch->name;
            }
        } else {
            $places['b'.$active->id] = (string) $active->name;
        }
        $branchIds = array_map(fn (string $key): int => (int) substr($key, 1), array_values(array_filter(array_keys($places), fn (string $key): bool => $key !== 'central')));
        $locations = DB::table('inventory_locations')->where('organisation_id', $organisationId)->where('is_active', true)
            ->where('type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)
            ->where(fn ($place) => $place->whereIn('branch_id', $branchIds)->when(isset($places['central']), fn ($central) => $central->orWhereNull('branch_id')))
            ->orderBy('name')->get(['id', 'public_id', 'name', 'branch_id']);
        $placeOf = $locations->mapWithKeys(fn (object $l): array => [(int) $l->id => $l->branch_id === null ? 'central' : 'b'.$l->branch_id])->all();
        $locationIds = array_map('intval', array_keys($placeOf));

        $stock = $locationIds === [] ? collect() : DB::table('inventory_stock_balances')->where('organisation_id', $organisationId)
            ->whereIn('inventory_location_id', $locationIds)->groupBy('inventory_sku_id', 'inventory_location_id')
            ->selectRaw('inventory_sku_id as sku, inventory_location_id as location, SUM(quantity)::float as quantity')->get();
        $levels = $locationIds === [] ? collect() : DB::table('inventory_reorder_levels')->where('organisation_id', $organisationId)
            ->whereIn('inventory_location_id', $locationIds)
            ->get(['inventory_sku_id as sku', 'inventory_location_id as location', 'reorder_level', 'max_level', 'lock_version']);
        $skuIds = array_values(array_unique(array_map('intval', [...$stock->where('quantity', '>', 0)->pluck('sku')->all(), ...$levels->pluck('sku')->all()])));
        $skus = $skuIds === [] ? collect() : DB::table('inventory_skus as s')->join('inventory_items as i', fn ($join) => $join->on('i.id', '=', 's.inventory_item_id')->on('i.organisation_id', '=', 's.organisation_id'))
            ->where('s.organisation_id', $organisationId)->whereIn('s.id', $skuIds)->where('s.is_active', true)
            ->orderBy('i.generic_name')->orderBy('s.sku_code')->limit(self::LIMIT)
            ->get(['s.id', 's.public_id', 's.sku_code', 's.stock_unit', 'i.generic_name', 'i.strength']);

        // Locations this person may save a level at.
        $editable = $canEdit ? $locations->filter(fn (object $l): bool => $l->branch_id === null ? $warehouse : (int) $l->branch_id === (int) $active->id)->values() : collect();

        $stockBy = [];
        foreach ($stock as $row) {
            $stockBy[(int) $row->sku][(int) $row->location] = (float) $row->quantity;
        }
        $levelBy = [];
        foreach ($levels as $row) {
            $levelBy[(int) $row->sku][(int) $row->location] = $row;
        }

        $below = 0;
        $rows = [];
        foreach ($skus as $sku) {
            $cells = [];
            foreach ($places as $key => $label) {
                $has = 0.0;
                $level = null;
                foreach ($placeOf as $locationId => $place) {
                    if ($place !== $key) {
                        continue;
                    }
                    $has += $stockBy[(int) $sku->id][$locationId] ?? 0.0;
                    if (isset($levelBy[(int) $sku->id][$locationId])) {
                        $level = ($level ?? 0.0) + (float) $levelBy[(int) $sku->id][$locationId]->reorder_level;
                    }
                }
                $state = $level === null ? 'none' : ($has <= 0 ? 'out' : ($has <= $level ? 'below' : 'ok'));
                $cells[] = ['place' => $key, 'level' => $level === null ? null : round($level, 3), 'has' => round($has, 3), 'state' => $state];
            }
            if (collect($cells)->contains(fn (array $cell): bool => in_array($cell['state'], ['out', 'below'], true))) {
                $below++;
            }
            $rows[] = [
                'skuPublicId' => (string) $sku->public_id,
                'code' => (string) $sku->sku_code,
                'name' => trim($sku->generic_name.' '.($sku->strength ?? '')),
                'unit' => (string) $sku->stock_unit,
                'cells' => $cells,
                // The levels this person may change, one per stock location, with the lock version the save expects.
                'editable' => $editable->map(fn (object $l): array => [
                    'locationPublicId' => (string) $l->public_id,
                    'location' => (string) $l->name,
                    'level' => isset($levelBy[(int) $sku->id][(int) $l->id]) ? (string) $levelBy[(int) $sku->id][(int) $l->id]->reorder_level : null,
                    'max' => isset($levelBy[(int) $sku->id][(int) $l->id]) && $levelBy[(int) $sku->id][(int) $l->id]->max_level !== null ? (string) $levelBy[(int) $sku->id][(int) $l->id]->max_level : null,
                    'lockVersion' => isset($levelBy[(int) $sku->id][(int) $l->id]) ? (int) $levelBy[(int) $sku->id][(int) $l->id]->lock_version : null,
                    'has' => round($stockBy[(int) $sku->id][(int) $l->id] ?? 0.0, 3),
                ])->all(),
            ];
        }

        return [
            'places' => array_map(fn (string $key, string $label): array => ['value' => $key, 'label' => $label], array_keys($places), array_values($places)),
            'rows' => $rows,
            'below' => $below,
            'canEdit' => $editable->isNotEmpty(),
            'expectedBranchId' => (int) $active->id,
        ];
    }
}
