<?php

declare(strict_types=1);

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Clinical\Services\ClinicalServiceCatalogueAdministrationService;
use App\Domain\Clinical\Services\ClinicalServiceCategories;
use App\Domain\Clinical\Services\UnifiedCatalogueSetupService;
use App\Domain\Organisation\Inventory\Models\InventorySku;
use App\Domain\Organisation\Inventory\Models\InventorySupplier;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Services\PricingReferenceAdministrationService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * IMP-2 (owner, 10 Dec 2026, "buat import untuk supplier dan services sekali"): the one-off import of the clinic's
 * suppliers, their price list per SKU, and its clinical services with Self-pay prices, for the kpjaya.com set-up.
 * It follows IMP-1 (CatalogueImportService): both files are checked completely first and refused with every problem
 * listed; then everything is written in one transaction through the existing services (SupplierSettingsService,
 * SupplierTermsService, UnifiedCatalogueSetupService) as one named actor, so every permission check, lock, version,
 * idempotency key and audit row is the usual one. A dry run does the whole write and rolls it back. A supplier name or
 * service code already in KPJaya is refused, so running the same file twice changes nothing. Supplier price list rows
 * name SKUs already in KPJaya: run the catalogue import first.
 */
final class SupplierServiceImportService
{
    public const SERVICE_COLUMNS = ['code', 'display_name', 'category', 'order_unit', 'self_pay_rm'];

    /** One row per supplier and SKU; a supplier with no price list yet has one row with sku_code blank. */
    public const SUPPLIER_COLUMNS = ['supplier_name', 'payment_terms_days', 'contact_name', 'business_phone', 'sku_code', 'pack_description', 'pack_quantity', 'pack_price_rm', 'lead_time_days', 'is_preferred'];

    public const SERVICE_PERMISSIONS = [ClinicalServiceCatalogueAdministrationService::PERMISSION, 'prices.publish.organisation', PricingReferenceAdministrationService::PERMISSION];

    public const SUPPLIER_PERMISSIONS = [SupplierSettingsService::PERMISSION, SupplierTermsService::PERMISSION];

    public function __construct(
        private CatalogueImportService $csv,
        private UnifiedCatalogueSetupService $setup,
        private SupplierSettingsService $suppliers,
        private SupplierTermsService $terms,
        private BranchAccessService $branches,
        private AuditRecorder $audit,
    ) {}

    /**
     * @return array{services:int, servicePrices:int, suppliers:int, supplierPrices:int, dryRun:bool}
     *
     * @throws CatalogueImportRefused when a file has a problem; nothing is written
     */
    public function run(User $actor, Branch $branch, ?string $servicesPath, ?string $suppliersPath, bool $dryRun): array
    {
        if ($servicesPath === null && $suppliersPath === null) {
            throw $this->refused(['Give a services file, a suppliers file, or both.']);
        }
        $actor = $actor->fresh()?->load(['roles.permissions', 'permissions']);
        if ($actor === null || ! $actor->is_active || $branch->organisation_id !== $actor->organisation_id || ! $branch->is_active) {
            throw $this->refused(['The actor must be an active account in the same organisation as an active branch.']);
        }
        $needed = [...($servicesPath === null ? [] : self::SERVICE_PERMISSIONS), ...($suppliersPath === null ? [] : self::SUPPLIER_PERMISSIONS)];
        $missing = array_values(array_filter(array_unique($needed), fn (string $p): bool => ! $actor->can($p)));
        if ($missing !== []) {
            throw $this->refused(['The actor lacks: '.implode(', ', $missing).'. Use a named Director account.']);
        }
        if (! $this->branches->hasEffectiveAssignment($actor, $branch)) {
            throw $this->refused(["The actor is not assigned to branch {$branch->code}."]);
        }

        [$services, $errors] = $servicesPath === null ? [[], []] : $this->readServices($actor, $servicesPath);
        [$suppliers, $supplierErrors] = $suppliersPath === null ? [[], []] : $this->readSuppliers($actor, $suppliersPath);
        $errors = [...$errors, ...$supplierErrors];
        if ($errors !== []) {
            throw $this->refused($errors);
        }

        $report = ['services' => 0, 'servicePrices' => 0, 'suppliers' => 0, 'supplierPrices' => 0, 'dryRun' => $dryRun];
        $cost = $actor->can(SupplierTermsService::COST_PERMISSION);
        try {
            DB::transaction(function () use ($actor, $branch, $services, $suppliers, $dryRun, $cost, &$report): void {
                $this->branches->select($actor, $branch);
                foreach ($services as $row) {
                    $this->setup->createClinicalService($actor, [
                        'code' => $row['code'], 'display_name' => $row['display_name'], 'order_unit' => $row['order_unit'], 'category' => $row['category'],
                        'prices' => $row['self_pay_sen'] === null ? [] : ['self_pay_sen' => $row['self_pay_sen']], 'expected_branch_id' => $branch->id,
                    ]);
                    $report['services']++;
                    $report['servicePrices'] += $row['self_pay_sen'] === null ? 0 : 1;
                }
                foreach ($suppliers as $supplier) {
                    $created = $this->suppliers->create($actor, [
                        'expected_branch_id' => $branch->id, 'idempotency_key' => (string) Str::uuid(), 'name' => $supplier['name'],
                        'contacts' => [['name' => $supplier['contact_name'], 'phone' => $supplier['business_phone'], 'country' => 'MY']],
                    ]);
                    if ($supplier['payment_terms_days'] !== null) {
                        $created = $this->suppliers->update($actor, $created, [
                            'expected_branch_id' => $branch->id, 'idempotency_key' => (string) Str::uuid(), 'lock_version' => $created->lock_version,
                            'fields' => ['payment_terms_days' => $supplier['payment_terms_days']],
                        ]);
                    }
                    foreach ($supplier['prices'] as $price) {
                        $this->terms->create($actor, [
                            'expected_branch_id' => $branch->id, 'idempotency_key' => (string) Str::uuid(),
                            'supplier_public_id' => $created->public_id, 'sku_public_id' => $price['sku_public_id'],
                            'pack_description' => $price['pack_description'], 'pack_quantity' => $price['pack_quantity'],
                            'lead_time_days' => $price['lead_time_days'], 'minimum_order_packs' => null, 'is_preferred' => $price['is_preferred'],
                            // Without the cost permission the key must be absent (the service prohibits it); readSuppliers refused any price then.
                            ...($cost ? ['pack_price_sen' => $price['pack_price_sen']] : []),
                        ]);
                        $report['supplierPrices']++;
                    }
                    $report['suppliers']++;
                }
                $this->branches->select($actor, $branch);
                abort_if($this->audit->record('inventory.supplier_service_import.recorded', null, ['services' => $report['services'], 'service_prices' => $report['servicePrices'], 'suppliers' => $report['suppliers'], 'supplier_prices' => $report['supplierPrices'], 'dry_run' => $dryRun], $actor, $branch) === null, 503, 'The import could not be audited. Nothing was saved.');
                if ($dryRun) {
                    throw new CatalogueDryRunComplete;
                }
            });
        } catch (CatalogueDryRunComplete) {
            // The dry run did every write and rolled them all back.
        }

        return $report;
    }

    /** @param list<string> $problems */
    private function refused(array $problems): CatalogueImportRefused
    {
        return new CatalogueImportRefused($problems, 'The supplier and service import was refused. Nothing was written.');
    }

    /** @return array{0:list<array{code:string, display_name:string, category:?string, order_unit:string, self_pay_sen:?int}>, 1:list<string>} */
    private function readServices(User $actor, string $path): array
    {
        [$records, $errors] = $this->csv->readCsv($path, self::SERVICE_COLUMNS, 'services');
        if ($errors !== []) {
            return [[], $errors];
        }
        $rows = [];
        $seen = [];
        foreach ($records as $line => $r) {
            $where = "services line {$line}";
            $code = Str::upper($r['code']);
            if ($code === '' || mb_strlen($code) > 64) {
                $errors[] = "{$where}: code is required, up to 64 characters.";
            } elseif (isset($seen[$code])) {
                $errors[] = "{$where}: code {$code} is also on line {$seen[$code]}.";
            } else {
                $seen[$code] = $line;
            }
            if ($r['display_name'] === '' || mb_strlen($r['display_name']) > 500) {
                $errors[] = "{$where}: display_name is required, up to 500 characters.";
            }
            if ($r['order_unit'] === '' || mb_strlen($r['order_unit']) > 100) {
                $errors[] = "{$where}: order_unit is required, for example session or test.";
            }
            $category = $r['category'] === '' ? null : $r['category'];
            if ($category !== null && ! in_array($category, ClinicalServiceCategories::NAMES, true)) {
                $errors[] = "{$where}: category must be blank or one of: ".implode(', ', ClinicalServiceCategories::NAMES).'.';
            }
            $rows[] = ['code' => $code, 'display_name' => $r['display_name'], 'category' => $category, 'order_unit' => $r['order_unit'], 'self_pay_sen' => $this->csv->sen($r['self_pay_rm'], "{$where}: self_pay_rm", $errors)];
        }
        $existing = DB::table('clinical_service_catalogue_items')->where('organisation_id', $actor->organisation_id)
            ->whereIn(DB::raw('UPPER(code)'), array_keys($seen))->pluck('code');
        foreach ($existing as $code) {
            $upper = Str::upper((string) $code);
            $errors[] = "services line {$seen[$upper]}: service code {$upper} already exists in KPJaya.";
        }

        return [$rows, $this->csv->limit($errors)];
    }

    /**
     * @return array{0:list<array{name:string, payment_terms_days:?int, contact_name:?string, business_phone:?string, prices:list<array<string,mixed>>}>, 1:list<string>}
     */
    private function readSuppliers(User $actor, string $path): array
    {
        [$records, $errors] = $this->csv->readCsv($path, self::SUPPLIER_COLUMNS, 'suppliers');
        if ($errors !== []) {
            return [[], $errors];
        }
        $cost = $actor->can(SupplierTermsService::COST_PERMISSION);
        $skuCodes = array_unique(array_filter(array_map(fn (array $r): string => Str::upper($r['sku_code']), $records)));
        $skus = InventorySku::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)
            ->whereIn(DB::raw('UPPER(sku_code)'), $skuCodes)->get()->keyBy(fn (InventorySku $s): string => Str::upper((string) $s->sku_code));
        $suppliers = [];
        $firstLine = [];
        $pairs = [];
        $preferred = [];
        foreach ($records as $line => $r) {
            $where = "suppliers line {$line}";
            if ($r['supplier_name'] === '' || mb_strlen($r['supplier_name']) > 200) {
                $errors[] = "{$where}: supplier_name is required, up to 200 characters.";

                continue;
            }
            $key = Str::lower((string) preg_replace('/\s+/u', ' ', $r['supplier_name']));
            $supplier = $suppliers[$key] ?? ['name' => $r['supplier_name'], 'payment_terms_days' => null, 'contact_name' => null, 'business_phone' => null, 'prices' => []];
            $firstLine[$key] ??= $line;
            $terms = null;
            if ($r['payment_terms_days'] !== '') {
                if (preg_match('/^\d{1,3}$/', $r['payment_terms_days']) !== 1 || (int) $r['payment_terms_days'] > 365) {
                    $errors[] = "{$where}: payment_terms_days must be whole days from 0 to 365 (0 = cash on delivery), or blank.";
                } else {
                    $terms = (int) $r['payment_terms_days'];
                }
            }
            // A supplier's own details may be given on any of its rows, but must not disagree.
            $differs = "for {$r['supplier_name']} differs from an earlier row; give one value.";
            $supplier['payment_terms_days'] = $this->agree($supplier['payment_terms_days'], $terms, "{$where}: payment_terms_days {$differs}", $errors);
            $supplier['contact_name'] = $this->agree($supplier['contact_name'], $r['contact_name'] === '' ? null : $r['contact_name'], "{$where}: contact_name {$differs}", $errors);
            $supplier['business_phone'] = $this->agree($supplier['business_phone'], $r['business_phone'] === '' ? null : $r['business_phone'], "{$where}: business_phone {$differs}", $errors);
            if (mb_strlen((string) $supplier['contact_name']) > 200 || mb_strlen((string) $supplier['business_phone']) > 40) {
                $errors[] = "{$where}: contact_name is up to 200 characters and business_phone up to 40.";
            }
            $skuCode = Str::upper($r['sku_code']);
            if ($skuCode === '') {
                foreach (['pack_description', 'pack_quantity', 'pack_price_rm', 'lead_time_days', 'is_preferred'] as $field) {
                    if ($r[$field] !== '') {
                        $errors[] = "{$where}: {$field} needs a sku_code on the same row.";
                    }
                }
                $suppliers[$key] = $supplier;

                continue;
            }
            $sku = $skus[$skuCode] ?? null;
            if ($sku === null) {
                $errors[] = "{$where}: SKU {$skuCode} is not an active SKU in KPJaya. Run the catalogue import first.";
            }
            if (isset($pairs[$key.'|'.$skuCode])) {
                $errors[] = "{$where}: {$r['supplier_name']} and SKU {$skuCode} are also on line {$pairs[$key.'|'.$skuCode]}.";
            }
            $pairs[$key.'|'.$skuCode] = $line;
            $priceSen = $this->csv->sen($r['pack_price_rm'], "{$where}: pack_price_rm", $errors);
            if ($priceSen !== null && ! $cost) {
                $errors[] = "{$where}: only an account that may see stock cost (a Director or Finance Officer) may import pack_price_rm.";
            }
            if (preg_match('/^\d{1,3}$/', $r['lead_time_days']) !== 1 || (int) $r['lead_time_days'] > 365) {
                $errors[] = "{$where}: lead_time_days is required with a sku_code, whole days from 0 to 365.";
            }
            $isPreferred = Str::lower($r['is_preferred']);
            if (! in_array($isPreferred, ['', 'yes', 'no'], true)) {
                $errors[] = "{$where}: is_preferred must be yes, no or blank.";
            } elseif ($isPreferred === 'yes') {
                if (isset($preferred[$skuCode])) {
                    $errors[] = "{$where}: SKU {$skuCode} already has a preferred supplier on line {$preferred[$skuCode]}.";
                }
                $preferred[$skuCode] = $line;
            }
            // Blank pack fields come from the SKU itself, as the catalogue import set them.
            $packQuantity = $r['pack_quantity'] !== '' ? $r['pack_quantity'] : ($sku === null ? '' : StockUnitQuantity::format(StockUnitQuantity::scaled((string) $sku->pack_size)));
            $packDescription = $r['pack_description'] !== '' ? $r['pack_description'] : trim(Str::ucfirst((string) $sku?->purchase_unit).' of '.(str_contains($packQuantity, '.') ? rtrim(rtrim($packQuantity, '0'), '.') : $packQuantity));
            if (mb_strlen($packDescription) > 60) {
                $errors[] = "{$where}: pack_description is up to 60 characters.";
            }
            if ($sku !== null) {
                $supplier['prices'][] = ['sku_public_id' => $sku->public_id, 'pack_description' => $packDescription, 'pack_quantity' => $packQuantity, 'pack_price_sen' => $priceSen, 'lead_time_days' => (int) $r['lead_time_days'], 'is_preferred' => $isPreferred === 'yes'];
            }
            $suppliers[$key] = $supplier;
        }
        $names = array_keys($suppliers);
        $existing = InventorySupplier::query()->where('organisation_id', $actor->organisation_id)
            ->whereIn(DB::raw("LOWER(REGEXP_REPLACE(name, '\\s+', ' ', 'g'))"), $names)->pluck('name');
        foreach ($existing as $name) {
            $key = Str::lower((string) preg_replace('/\s+/u', ' ', (string) $name));
            $errors[] = "suppliers line {$firstLine[$key]}: supplier {$name} already exists in KPJaya.";
        }

        return [array_values($suppliers), $this->csv->limit($errors)];
    }

    /**
     * @template T of int|string
     *
     * @param  T|null  $current
     * @param  T|null  $value
     * @param  list<string>  $errors
     * @return T|null
     */
    private function agree(int|string|null $current, int|string|null $value, string $problem, array &$errors): int|string|null
    {
        if ($value !== null && $current !== null && $current !== $value) {
            $errors[] = $problem;
        }

        return $current ?? $value;
    }
}
