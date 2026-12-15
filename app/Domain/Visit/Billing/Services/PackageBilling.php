<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Clinical\Packages\CataloguePackage;
use App\Domain\Clinical\Packages\CataloguePackageItem;
use App\Domain\Visit\Models\Visit;
use Illuminate\Validation\ValidationException;

/**
 * PKG-4b (owner, 14 Dec 2026): on a Self-pay bill, the items the doctor ordered from a package are billed as one
 * package line at the package price, with the items under it at RM 0.00. A package applies only when every one of its
 * items was given in at least the package quantity (all or nothing); otherwise its items keep their own prices. Any
 * quantity beyond the package goes on its own line at the item's own price. Each item line keeps its own price entry
 * and stores its share of the package price, split in proportion to its own price (owner: reports share the price).
 * Run on every draft build and again at finalisation, so a coverage, price or quantity change is always reflected.
 */
final class PackageBilling
{
    /** Transient keys a bill source line carries to this step; never stored. */
    public const PACKAGE = '_package_id';

    public const ITEM = '_item';

    public function __construct(private PriceResolutionService $prices) {}

    /**
     * @param  list<array<string, mixed>>  $lines  priced source lines
     * @return list<array<string, mixed>>
     */
    public function apply(Visit $visit, array $lines): array
    {
        $ids = array_values(array_unique(array_filter(array_column($lines, self::PACKAGE))));
        $packages = $ids === [] || $visit->coverage_type !== 'self_pay' ? collect()
            : CataloguePackage::query()->where('organisation_id', $visit->organisation_id)->whereIn('id', $ids)->where('is_active', true)
                ->with('items')->orderBy('id')->sharedLock()->get()->keyBy('id');
        $groups = [];
        foreach ($packages as $package) {
            $group = $this->group($visit, $package, array_filter($lines, fn (array $line): bool => ($line[self::PACKAGE] ?? null) === $package->id));
            if ($group !== null) {
                $groups[$package->id] = $group;
            }
        }
        $result = [];
        foreach ($lines as $line) {
            $id = $line[self::PACKAGE] ?? null;
            if ($id !== null && isset($groups[$id])) {
                // The whole package goes where its first item would have been, so its items read together under it.
                array_push($result, ...$groups[$id]);
                $groups[$id] = [];

                continue;
            }
            unset($line[self::PACKAGE], $line[self::ITEM]);
            $result[] = $line;
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines  the lines ordered from this package
     * @return list<array<string, mixed>>|null the package line, its items and any extra lines; null when it does not apply
     */
    private function group(Visit $visit, CataloguePackage $package, array $lines): ?array
    {
        $needed = [];
        foreach ($package->items as $item) {
            $needed[self::key($item)] = ExactMoney::quantity((string) $item->quantity);
        }
        $given = [];
        foreach ($lines as $line) {
            $key = (string) $line[self::ITEM];
            if (! isset($needed[$key])) {
                return null; // Not an item of this package any more (the package was edited): bill items at their own prices.
            }
            $given[$key] = ($given[$key] ?? 0) + ExactMoney::quantity((string) $line['quantity']);
        }
        foreach ($needed as $key => $quantity) {
            if (($given[$key] ?? 0) < $quantity) {
                return null; // Less than the package: its price no longer applies.
            }
        }
        try {
            [$packageLine] = $this->prices->price($visit, [[
                'line_type' => 'package', 'source_key' => 'package:'.$package->id, 'charge_key' => 'package:'.$package->id,
                'dispensary_item_id' => null, 'service_delivery_id' => null, 'dispensary_service_line_id' => null, 'consultation_checkout_id' => null,
                'display_name' => $package->display_name, 'code_snapshot' => $package->code, 'unit_snapshot' => 'package', 'quantity' => '1.000',
                'source_fingerprint' => hash('sha256', json_encode(['package', $package->id, array_column($lines, 'source_fingerprint')], JSON_THROW_ON_ERROR)),
            ]]);
        } catch (ValidationException) {
            return null; // No Self-pay package price at this branch: the items keep their own prices.
        }
        $packageLine['catalogue_package_id'] = $package->id;
        $included = [];
        $extras = [];
        foreach ($lines as $line) {
            unset($line[self::PACKAGE]);
            $key = (string) $line[self::ITEM];
            unset($line[self::ITEM]);
            $quantity = ExactMoney::quantity((string) $line['quantity']);
            $inside = min($quantity, $needed[$key]);
            $needed[$key] -= $inside;
            if ($inside === 0) {
                $extras[] = $line; // A second line of an item already complete: billed as it is.

                continue;
            }
            if ($quantity > $inside) {
                $extras[] = [...$line, 'source_key' => $line['source_key'].':extra', 'quantity' => ExactMoney::decimal($quantity - $inside),
                    'line_total_sen' => ExactMoney::line($quantity - $inside, (int) $line['unit_price_sen'])];
            }
            $included[] = [...$line, 'quantity' => ExactMoney::decimal($inside), 'unit_price_sen' => 0, 'line_total_sen' => 0,
                'catalogue_package_id' => $package->id, 'package_share_sen' => 0, '_basis' => ExactMoney::line($inside, (int) $line['unit_price_sen'])];
        }

        return [$packageLine, ...$this->share($included, (int) $packageLine['line_total_sen']), ...$extras];
    }

    /**
     * Splits the package price over its item lines in proportion to their own prices (by quantity if every own price is
     * zero); the remainder sen go to the largest fractions first, so the shares always add up to the package price.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function share(array $lines, int $total): array
    {
        $basis = array_map(fn (array $line): int => (int) $line['_basis'], $lines);
        if (array_sum($basis) === 0) {
            $basis = array_map(fn (array $line): int => ExactMoney::quantity((string) $line['quantity']), $lines);
        }
        $sum = array_sum($basis);
        $shares = [];
        $remainders = [];
        foreach ($basis as $i => $weight) {
            $shares[$i] = intdiv($total * $weight, $sum);
            $remainders[$i] = ($total * $weight) % $sum;
        }
        arsort($remainders);
        foreach (array_slice(array_keys($remainders), 0, $total - array_sum($shares)) as $i) {
            $shares[$i]++;
        }
        foreach ($lines as $i => $line) {
            unset($lines[$i]['_basis']);
            $lines[$i]['package_share_sen'] = $shares[$i];
        }

        return $lines;
    }

    public static function key(CataloguePackageItem $item): string
    {
        return $item->clinical_service_catalogue_item_id !== null
            ? 'service:'.$item->clinical_service_catalogue_item_id
            : 'medicine:'.$item->medicine_catalogue_item_id;
    }
}
