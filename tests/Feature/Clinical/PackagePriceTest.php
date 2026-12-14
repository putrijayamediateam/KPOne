<?php

namespace Tests\Feature\Clinical;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Clinical\Packages\CataloguePackage;
use App\Domain\Clinical\Packages\PackageCatalogueService;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Models\PriceEntry;
use App\Domain\Visit\Billing\Services\PricePublicationService;
use App\Domain\Visit\Billing\Services\PricingReferenceAdministrationService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * PKG-2 (owner, 14 Dec 2026; PACKAGE-DESIGN.md): a package's one Self-pay price is published like every price, by the
 * price publishers; every item must be priced first, and a price not lower than the items needs a confirmation.
 */
class PackagePriceTest extends ClinicalTestCase
{
    private User $director;

    private PriceBook $clinicWide;

    private ChargeDefinition $serviceCharge;

    private ChargeDefinition $medicineCharge;

    protected function setUp(): void
    {
        parent::setUp();
        $this->director = $this->actor('director');
        $this->selectBranch($this->director);
        $references = app(PricingReferenceAdministrationService::class);
        $this->clinicWide = $references->createPriceBook($this->director, null, ['name' => 'Synthetic self-pay', 'price_tier' => 'self_pay']);
        $owner = ['organisation_id' => $this->organisation->id, 'created_by_user_id' => $this->director->id, 'updated_by_user_id' => $this->director->id];
        $service = ClinicalServiceCatalogueItem::factory()->create([...$owner, 'code' => 'SYN-SVC', 'display_name' => 'Synthetic blood test']);
        $medicine = MedicineCatalogueItem::factory()->create([...$owner, 'code' => 'SYN-MED', 'display_name' => 'Synthetic tablet']);
        $this->serviceCharge = $references->createServiceCharge($this->director, $service, ['code' => 'SYN-SVC', 'display_name' => 'Synthetic blood test']);
        $this->medicineCharge = $references->createMedicineCharge($this->director, $medicine, ['code' => 'SYN-MED', 'display_name' => 'Synthetic tablet']);
    }

    private function package(string $code = 'PKG-SYN'): CataloguePackage
    {
        return app(PackageCatalogueService::class)->save($this->director, null, [
            'idempotency_key' => (string) Str::uuid(), 'code' => $code, 'display_name' => 'Synthetic package',
            'items' => [
                ['type' => 'service', 'public_id' => ClinicalServiceCatalogueItem::query()->where('code', 'SYN-SVC')->value('public_id'), 'quantity' => '1'],
                ['type' => 'medicine', 'public_id' => MedicineCatalogueItem::query()->where('code', 'SYN-MED')->value('public_id'), 'quantity' => '2.5'],
            ],
            'diagnosis_ids' => [],
        ]);
    }

    private function charge(CataloguePackage $package): ChargeDefinition
    {
        return ChargeDefinition::query()->where('catalogue_package_id', $package->id)->sole();
    }

    private function publish(ChargeDefinition $charge, int $sen, bool $confirm = false, ?PriceBook $book = null, ?User $actor = null): PriceEntry
    {
        $book ??= $this->clinicWide;
        $version = (int) DB::table('price_entries')->where('price_book_id', $book->id)->where('charge_definition_id', $charge->id)->max('version');

        return app(PricePublicationService::class)->publish($actor ?? $this->director, $book, $charge, $sen, $version, $this->branch->id, $confirm);
    }

    private function priceItems(): void
    {
        $this->publish($this->serviceCharge, 5000);   // RM 50.00 × 1
        $this->publish($this->medicineCharge, 1000);  // RM 10.00 × 2.5 = RM 25.00, so the items total RM 75.00
    }

    /** @return array<string, string> */
    private function refusal(callable $call): array
    {
        try {
            $call();
        } catch (ValidationException $exception) {
            return array_map(fn (array $messages): string => $messages[0], $exception->errors());
        }
        $this->fail('Expected a refusal.');
    }

    public function test_a_package_gets_one_package_charge_that_follows_its_name_and_is_kept_out_of_pricing_and_panel_prices(): void
    {
        $package = $this->package();
        $charge = $this->charge($package);
        $this->assertSame(['package', 'PKG-SYN', 'package:'.$package->id, 'Synthetic package'], [$charge->type, $charge->code, $charge->source_key, $charge->display_name]);

        app(PackageCatalogueService::class)->save($this->director, $package, [
            'idempotency_key' => (string) Str::uuid(), 'lock_version' => 1, 'code' => 'PKG-SYN', 'display_name' => 'Synthetic renamed',
            'items' => [['type' => 'service', 'public_id' => ClinicalServiceCatalogueItem::query()->where('code', 'SYN-SVC')->value('public_id'), 'quantity' => '1']],
            'diagnosis_ids' => [],
        ]);
        $this->assertSame('Synthetic renamed', $charge->fresh()->display_name);

        $this->actingAs($this->director)->get(route('pricing.index'))->assertInertia(fn (Assert $page) => $page
            ->where('charges', fn ($charges) => collect($charges)->doesntContain('code', 'PKG-SYN')));
        $references = app(PricingReferenceAdministrationService::class);
        foreach ([fn () => $references->deactivateCharge($this->director, $charge), fn () => $references->updateCharge($this->director, $charge, ['display_name' => 'Other'])] as $call) {
            $this->assertArrayHasKey('charge', $this->refusal($call));
        }

        $this->actingAs($this->director)->get('/panel-price-changes')->assertInertia(fn (Assert $page) => $page
            ->where('charges', fn ($charges) => collect($charges)->doesntContain('code', 'PKG-SYN')));
    }

    public function test_a_package_is_priced_only_once_every_item_has_a_price_and_a_lower_price_publishes_plainly(): void
    {
        $charge = $this->charge($this->package());
        $this->assertSame(
            ['amount_sen' => 'Give these items their own Self-pay price here first: Synthetic blood test, Synthetic tablet.'],
            $this->refusal(fn () => $this->publish($charge, 6000)),
        );

        $this->priceItems();
        $entry = $this->publish($charge, 6000);
        $this->assertSame([6000, 1], [(int) $entry->unit_price_sen, (int) $entry->version]);
        $audit = AuditLog::query()->where('event', 'billing.price_published')->latest('id')->first();
        $this->assertSame(['record_version' => 1], $audit->metadata);
    }

    public function test_a_price_not_lower_than_the_items_needs_a_confirmation_that_is_audited(): void
    {
        $charge = $this->charge($this->package());
        $this->priceItems();
        $this->assertSame(
            ['confirm_not_lower' => 'RM 75.00 is not lower than the items bought one by one (RM 75.00). Publish it anyway?'],
            $this->refusal(fn () => $this->publish($charge, 7500)),
        );
        $this->assertSame(0, PriceEntry::query()->where('charge_definition_id', $charge->id)->count());

        $this->publish($charge, 7500, confirm: true);
        $audit = AuditLog::query()->where('event', 'billing.price_published')->latest('id')->first();
        $this->assertSame(['record_version' => 1, 'package_price_not_lower' => true], $audit->metadata);
    }

    public function test_an_archived_package_and_a_panel_book_are_refused(): void
    {
        $package = $this->package();
        $charge = $this->charge($package);
        $this->priceItems();
        $panel = PriceBook::query()->forceCreate(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'scope_key' => 'panel:default',
            'name' => 'Synthetic panel', 'currency' => 'MYR', 'price_tier' => 'panel', 'is_active' => true]);
        $this->assertArrayHasKey('prices', $this->refusal(fn () => $this->publish($charge, 6000, book: $panel)));

        app(PackageCatalogueService::class)->setActive($this->director, $package, false, ['lock_version' => 1, 'idempotency_key' => (string) Str::uuid()]);
        $this->assertSame(['amount_sen' => 'Make the package active before pricing it.'], $this->refusal(fn () => $this->publish($charge, 6000)));
    }

    public function test_a_branch_book_reads_item_prices_from_the_clinic_wide_book_when_it_has_none(): void
    {
        $charge = $this->charge($this->package());
        $this->priceItems();
        $branchBook = app(PricingReferenceAdministrationService::class)->createPriceBook($this->director, $this->branch, ['name' => 'Synthetic branch', 'price_tier' => 'self_pay']);
        $this->publish($this->serviceCharge, 2000, book: $branchBook); // the branch's own price: items now total RM 45.00 here

        $this->assertArrayHasKey('confirm_not_lower', $this->refusal(fn () => $this->publish($charge, 5000, book: $branchBook)));
        $this->publish($charge, 4000, book: $branchBook);

        $this->actingAs($this->director)->get('/catalogue/packages')->assertInertia(fn (Assert $page) => $page
            ->where("packages.0.prices.{$branchBook->public_id}.itemsTotalSen", 4500)
            ->where("packages.0.prices.{$branchBook->public_id}.current.amountSen", 4000)
            ->where("packages.0.prices.{$this->clinicWide->public_id}.itemsTotalSen", 7500)
            ->where("packages.0.prices.{$this->clinicWide->public_id}.current", null));
    }

    public function test_the_finance_officer_opens_the_page_to_publish_but_cannot_change_packages_and_a_ca_cannot_open_it(): void
    {
        $package = $this->package();
        $this->priceItems();
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);

        $this->actingAs($finance)->get('/catalogue/packages')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('canManage', false)->where('canPublish', true)->where('options.services', [])
            ->where('packages.0.code', 'PKG-SYN'));
        $this->post("/catalogue/packages/{$package->public_id}/price", [
            'price_book_public_id' => $this->clinicWide->public_id, 'amount_sen' => 6000, 'expected_version' => 0, 'expected_branch_id' => $this->branch->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(6000, (int) PriceEntry::query()->where('charge_definition_id', $this->charge($package)->id)->value('unit_price_sen'));
        $this->post('/catalogue/packages', ['idempotency_key' => (string) Str::uuid()])->assertForbidden();

        $this->actingAs($this->actor('ca'))->get('/catalogue/packages')->assertForbidden();
    }
}
