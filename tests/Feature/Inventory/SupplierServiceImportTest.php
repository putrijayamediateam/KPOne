<?php

namespace Tests\Feature\Inventory;

use App\Domain\Identity\Models\StaffProfile;
use App\Domain\Organisation\Inventory\Services\CatalogueImportRefused;
use App\Domain\Organisation\Inventory\Services\CatalogueImportService;
use App\Domain\Organisation\Inventory\Services\SupplierServiceImportService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;
use Tests\Support\StaffBranchAssignmentBootstrapper;

/** IMP-2 (owner, 10 Dec 2026): the one-off supplier, supplier price list and clinical service import, every row or none. Synthetic data only. */
final class SupplierServiceImportTest extends VisitTestCase
{
    private User $director;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->director = $this->staff('director');
        // Two SKUs to price, made the way kpjaya.com makes them: through the catalogue import.
        app(CatalogueImportService::class)->run($this->staff('administrator'), $this->branch, $this->file([
            'IMP2-A,Synthetic A,synthetamol,500 mg,Tablet,Analgesic,,,box,100,tablet,tablet,,1.00,',
            'IMP2-B,Synthetic B,synthetamol,250 mg,Tablet,Analgesic,,,box,30,tablet,tablet,,2.00,',
        ], implode(',', CatalogueImportService::CATALOGUE_COLUMNS)), null, false);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function staff(string $role): User
    {
        $actor = (new GovernedStockFixture($this->branch))->actor($role);
        $other = Branch::query()->where('organisation_id', $this->branch->organisation_id)->whereKeyNot($this->branch->id)->where('is_active', true)->orderBy('id')->first();
        if ($other !== null) {
            StaffBranchAssignmentBootstrapper::create(StaffProfile::query()->where('user_id', $actor->id)->firstOrFail(), $other, ['is_primary' => false]);
        }

        return $actor;
    }

    /** @param  list<string>  $rows */
    private function file(array $rows, string $header): string
    {
        $path = tempnam(sys_get_temp_dir(), 'imp2-');
        file_put_contents($path, "\xEF\xBB\xBF".$header."\r\n".implode("\r\n", $rows)."\r\n");
        $this->files[] = $path;

        return $path;
    }

    /** @param  list<string>  $rows */
    private function services(array $rows): string
    {
        return $this->file($rows, implode(',', SupplierServiceImportService::SERVICE_COLUMNS));
    }

    /** @param  list<string>  $rows */
    private function suppliers(array $rows): string
    {
        return $this->file($rows, implode(',', SupplierServiceImportService::SUPPLIER_COLUMNS));
    }

    private function import(?string $services, ?string $suppliers, bool $dryRun = false, ?User $actor = null): array
    {
        return app(SupplierServiceImportService::class)->run($actor ?? $this->director, $this->branch, $services, $suppliers, $dryRun);
    }

    /** @return list<string> */
    private function refusal(callable $call): array
    {
        try {
            $call();
        } catch (CatalogueImportRefused $refused) {
            return $refused->problems;
        }
        $this->fail('The import was not refused.');
    }

    /** @return list<int> */
    private function counts(): array
    {
        return [
            DB::table('clinical_service_catalogue_items')->count(), DB::table('inventory_suppliers')->count(), DB::table('inventory_supplier_sku_terms')->count(),
            DB::table('price_entries')->count(), DB::table('audit_logs')->where('event', 'inventory.supplier_service_import.recorded')->count(),
        ];
    }

    public function test_a_clean_import_creates_services_with_prices_suppliers_terms_and_price_lists_and_one_audit_row(): void
    {
        $report = $this->import(
            $this->services(['IMP2-NEB,Synthetic nebulisation,Procedure(s),session,25.00', 'IMP2-OTO,Synthetic otoscopy,,session,']),
            $this->suppliers([
                'Synthetic Pharma Sdn Bhd,60,Synthetic Contact,03-2123 4567,imp2-a,,,44.10,7,yes',
                'Synthetic  pharma sdn bhd,,,,IMP2-B,Box of 30,30,12.00,7,',
                'Synthetic Trading,0,,,,,,,,',
            ]),
        );

        $this->assertSame(['services' => 2, 'servicePrices' => 1, 'suppliers' => 2, 'supplierPrices' => 2, 'dryRun' => false], $report);
        $neb = DB::table('clinical_service_catalogue_items')->where('code', 'IMP2-NEB')->first(['category', 'order_unit']);
        $this->assertSame(['Procedure(s)', 'session'], [$neb->category, $neb->order_unit]);
        $pharma = DB::table('inventory_suppliers')->where('name', 'Synthetic Pharma Sdn Bhd')->first();
        $this->assertSame(60, (int) $pharma->payment_terms_days);
        $this->assertSame('Synthetic Contact', $pharma->contact_name);
        $this->assertSame(0, (int) DB::table('inventory_suppliers')->where('name', 'Synthetic Trading')->value('payment_terms_days'));
        $a = DB::table('inventory_supplier_sku_terms as t')->join('inventory_skus as s', 's.id', '=', 't.inventory_sku_id')->where('s.sku_code', 'IMP2-A')->first(['t.pack_description', 't.pack_quantity', 't.pack_price_sen', 't.lead_time_days', 't.is_preferred']);
        // Blank pack fields came from the SKU the catalogue import made (box of 100).
        $this->assertSame(['Box of 100', 4410, 7, true], [$a->pack_description, (int) $a->pack_price_sen, (int) $a->lead_time_days, (bool) $a->is_preferred]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.supplier_service_import.recorded')->count());
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'inventory.supplier_terms.created')->count());
    }

    public function test_a_dry_run_reports_the_same_counts_and_writes_nothing_then_a_second_real_run_is_refused(): void
    {
        $services = $this->services(['IMP2-DRY,Synthetic dressing,Procedure(s),session,20.00']);
        $suppliers = $this->suppliers(['Synthetic Dry Supplier,30,,,IMP2-A,,,5.00,3,']);
        $before = $this->counts();

        $this->assertSame(['services' => 1, 'servicePrices' => 1, 'suppliers' => 1, 'supplierPrices' => 1, 'dryRun' => true], $this->import($services, $suppliers, true));
        $this->assertSame($before, $this->counts());

        $this->assertSame(1, $this->import($services, $suppliers)['suppliers']);
        $after = $this->counts();
        $problems = $this->refusal(fn () => $this->import($services, $suppliers));
        $this->assertContains('services line 2: service code IMP2-DRY already exists in KPJaya.', $problems);
        $this->assertContains('suppliers line 2: supplier Synthetic Dry Supplier already exists in KPJaya.', $problems);
        $this->assertSame($after, $this->counts());
    }

    public function test_bad_rows_refuse_both_files_with_every_problem_and_nothing_is_written(): void
    {
        $before = $this->counts();
        $problems = $this->refusal(fn () => $this->import(
            $this->services(['IMP2-X,,Surgery,,1.234', 'imp2-x,Synthetic again,,session,']),
            $this->suppliers([
                ',30,,,,,,,,',
                'Synthetic Bad,400,,,NO-SUCH-SKU,,,abc,,maybe',
                'Synthetic Bad,30,,,,Box,,,,',
                'Synthetic Pair,10,,,IMP2-A,,,,5,yes',
                'Synthetic Pair,20,,,IMP2-A,,,,5,yes',
            ]),
        ));

        foreach ([
            'services line 2: display_name is required',
            'services line 2: order_unit is required',
            'services line 2: category must be blank or one of',
            'services line 2: self_pay_rm must be ringgit',
            'services line 3: code IMP2-X is also on line 2.',
            'suppliers line 2: supplier_name is required',
            'suppliers line 3: payment_terms_days must be whole days',
            'suppliers line 3: SKU NO-SUCH-SKU is not an active SKU in KPJaya',
            'suppliers line 3: pack_price_rm must be ringgit',
            'suppliers line 3: lead_time_days is required',
            'suppliers line 3: is_preferred must be yes, no or blank.',
            'suppliers line 4: pack_description needs a sku_code',
            'suppliers line 6: payment_terms_days for Synthetic Pair differs',
            'suppliers line 6: Synthetic Pair and SKU IMP2-A are also on line 5.',
            'suppliers line 6: SKU IMP2-A already has a preferred supplier on line 5.',
        ] as $expected) {
            $this->assertNotEmpty(array_filter($problems, fn (string $p): bool => str_starts_with($p, $expected)), "Missing: {$expected}\n".implode("\n", $problems));
        }
        $this->assertSame($before, $this->counts());
    }

    public function test_the_actor_needs_the_permissions_of_the_files_given_and_supplier_prices_need_cost(): void
    {
        $before = $this->counts();
        $this->assertStringContainsString('The actor lacks', $this->refusal(fn () => $this->import($this->services(['IMP2-P,Synthetic,,session,']), null, false, $this->staff('ca')))[0]);
        $this->assertSame(['Give a services file, a suppliers file, or both.'], $this->refusal(fn () => $this->import(null, null)));
        $wrong = $this->file(['Synthetic'], 'name');
        $this->assertStringStartsWith('The first row of the suppliers file must be exactly: supplier_name,', $this->refusal(fn () => $this->import(null, $wrong))[0]);

        // An Administrator may import suppliers and services, but not supplier prices (stock cost).
        $admin = $this->staff('administrator');
        $problems = $this->refusal(fn () => $this->import(null, $this->suppliers(['Synthetic Cost,,,,IMP2-B,,,3.00,2,']), false, $admin));
        $this->assertStringContainsString('only an account that may see stock cost', $problems[0]);
        $this->assertSame($before, $this->counts());
        $report = $this->import($this->services(['IMP2-ADM,Synthetic admin service,Other service,session,8.00']), $this->suppliers(['Synthetic No Price,,,,IMP2-B,,,,2,']), false, $admin);
        $this->assertSame(['services' => 1, 'servicePrices' => 1, 'suppliers' => 1, 'supplierPrices' => 1, 'dryRun' => false], $report);
        $this->assertNull(DB::table('inventory_supplier_sku_terms')->latest('id')->value('pack_price_sen'));
    }

    public function test_the_console_command_prints_counts_or_problems(): void
    {
        $services = $this->services(['IMP2-CLI,Synthetic console service,Investigation(s),test,10.00']);
        $args = ['--services' => $services, '--actor' => $this->director->email, '--branch' => $this->branch->code];

        $this->artisan('inventory:import-suppliers-services', [...$args, '--dry-run' => true])->expectsOutputToContain('Dry run')->assertExitCode(0);
        $this->assertSame(0, DB::table('clinical_service_catalogue_items')->where('code', 'IMP2-CLI')->count());
        $this->artisan('inventory:import-suppliers-services', $args)->assertExitCode(0);
        $this->assertSame(1, DB::table('clinical_service_catalogue_items')->where('code', 'IMP2-CLI')->count());
        $this->artisan('inventory:import-suppliers-services', $args)->expectsOutputToContain('already exists in KPJaya')->assertExitCode(1);
        $this->artisan('inventory:import-suppliers-services', [...$args, '--actor' => 'nobody@example.test'])->expectsOutputToContain('No account has that --actor email.')->assertExitCode(1);
    }
}
