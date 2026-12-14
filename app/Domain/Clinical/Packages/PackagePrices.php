<?php

namespace App\Domain\Clinical\Packages;

use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Models\PriceEntry;
use Illuminate\Support\Collection;

/**
 * PKG-2 (owner, 14 Dec 2026): a package's Self-pay prices and the total of its items bought one by one, per price book.
 * Items are read the way billing resolves a Self-pay price: the branch's own book first, then the clinic-wide book.
 */
final class PackagePrices
{
    /** @return Collection<int, PriceBook> */
    public function selfPayBooks(int $organisationId): Collection
    {
        return PriceBook::query()->where('organisation_id', $organisationId)->where('price_tier', 'self_pay')
            ->where('currency', 'MYR')->where('is_active', true)->orderByRaw('branch_id IS NOT NULL')->orderBy('name')->get();
    }

    /** @return array{amountSen:int,version:int}|null */
    public function current(int $chargeId, PriceBook $book): ?array
    {
        $entry = PriceEntry::query()->where('price_book_id', $book->id)->where('charge_definition_id', $chargeId)
            ->where('effective_at', '<=', now()->utc())->orderByDesc('version')->first(['unit_price_sen', 'version']);

        return $entry === null ? null : ['amountSen' => (int) $entry->unit_price_sen, 'version' => (int) $entry->version];
    }

    /** The newest version in the book, effective or not: the version a new publish must follow. */
    public function version(int $chargeId, PriceBook $book): int
    {
        return (int) PriceEntry::query()->where('price_book_id', $book->id)->where('charge_definition_id', $chargeId)->max('version');
    }

    /**
     * @param  Collection<int, PriceBook>  $books  the organisation's active Self-pay books, for the clinic-wide fallback
     * @return array{totalSen:int|null, missing:list<string>}
     */
    public function itemsTotal(CataloguePackage $package, PriceBook $book, Collection $books): array
    {
        $clinicWide = $books->first(fn (PriceBook $candidate): bool => $candidate->branch_id === null);
        $charges = ChargeDefinition::query()->where('organisation_id', $package->organisation_id)->where('is_active', true)
            ->whereIn('source_key', $package->items->map(fn (CataloguePackageItem $item): string => $this->sourceKey($item))->all())
            ->get(['id', 'source_key'])->keyBy('source_key');
        $total = 0;
        $missing = [];
        foreach ($package->items as $item) {
            $charge = $charges->get($this->sourceKey($item));
            $price = $charge === null ? null : ($this->current($charge->id, $book)
                ?? ($book->branch_id !== null && $clinicWide !== null ? $this->current($charge->id, $clinicWide) : null));
            if ($price === null) {
                $missing[] = (string) ($item->service ?? $item->medicine)?->display_name;

                continue;
            }
            // Same rounding as an invoice line: round(quantity × unit price).
            $total += (int) round((float) $item->quantity * $price['amountSen']);
        }

        return ['totalSen' => $missing === [] ? $total : null, 'missing' => $missing];
    }

    private function sourceKey(CataloguePackageItem $item): string
    {
        return $item->clinical_service_catalogue_item_id !== null
            ? 'service:'.$item->clinical_service_catalogue_item_id
            : 'medicine:'.$item->medicine_catalogue_item_id;
    }
}
