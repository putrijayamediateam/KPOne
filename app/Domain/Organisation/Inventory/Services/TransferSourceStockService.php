<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\InventorySku;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Inventory rebuild, Menu 2 (owner, 15 Dec 2026): how much of a medicine is usable at a transfer's source, shown beside
 * the quantity on the stock request form. Read only. It follows the Live stock rule (owner, 15 Dec 2026): a person sees
 * their own branch; another branch only with the all-branches permission; the Central store with that permission or
 * the Central store page's. Otherwise the figure is not shown (visible false), never guessed.
 */
final class TransferSourceStockService
{
    public function __construct(private InventoryBatchEligibility $eligibility) {}

    /** @return array{visible: bool, quantity: ?string, unit: ?string, place: ?string} */
    public function free(User $actor, string $locationPublicId, string $skuPublicId): array
    {
        $branch = app(BranchAccessService::class)->activeBranch($actor);
        abort_unless($actor->is_active && $actor->can('inventory.view.branch') && $branch !== null, 403);
        $location = InventoryLocation::query()->where('organisation_id', $actor->organisation_id)->where('public_id', $locationPublicId)
            ->where('is_active', true)->where('type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)->firstOrFail();
        $sku = InventorySku::query()->where('organisation_id', $actor->organisation_id)->where('public_id', $skuPublicId)->firstOrFail();

        $visible = match (true) {
            $location->branch_id !== null && (int) $location->branch_id === $branch->id => true,
            $actor->can(InventoryDirectoryService::ALL_BRANCHES_PERMISSION) => true,
            $location->branch_id === null => CentralStoreService::canOpen($actor),
            default => false,
        };
        if (! $visible) {
            return ['visible' => false, 'quantity' => null, 'unit' => null, 'place' => null];
        }

        // Usable as on the Central store page: a branch hold does not apply to the organisation store.
        $usable = $location->branch_id === null ? "(e.eligibility_reason IS NULL OR e.eligibility_reason = 'held')" : 'e.eligibility_reason IS NULL';
        $quantity = DB::table('inventory_stock_balances as balance')
            ->joinSub($this->eligibility->query($actor->organisation_id, $branch), 'e', fn ($j) => $j->on('e.id', '=', 'balance.inventory_batch_id')->on('e.organisation_id', '=', 'balance.organisation_id'))
            ->where('balance.organisation_id', $actor->organisation_id)->where('balance.inventory_location_id', $location->id)
            ->where('balance.inventory_sku_id', $sku->id)->where('balance.quantity', '>', 0)->whereRaw($usable)
            ->selectRaw('COALESCE(SUM(balance.quantity), 0)::text as quantity')->value('quantity');

        return ['visible' => true, 'quantity' => StockUnitQuantity::format(StockUnitQuantity::scaled((string) $quantity, true)), 'unit' => (string) $sku->stock_unit, 'place' => (string) $location->name];
    }
}
