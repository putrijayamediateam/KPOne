<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Clinical\Services\UnifiedCatalogueSetupService;
use App\Domain\Organisation\Inventory\Models\InventoryItem;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\InventorySku;
use App\Domain\Organisation\Inventory\Services\InventoryReferenceAdministrationService;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Services\PricingReferenceAdministrationService;
use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Tests\Support\PanelPriceFixture;

class UnifiedCatalogueSetupTest extends ClinicalTestCase
{
    public function test_one_medicine_submission_creates_linked_inventory_stock_costs_and_tariffs(): void
    {
        // Roles review (owner, 30 Nov 2026): opening stock needs a CA-family role, which no longer holds the catalogue, so the
        // catalogue editors are not offered the initial stock section; this one-form path is proven with a CA Supervisor
        // given the catalogue and price permissions directly.
        $this->selectBranch($this->actor('administrator'));
        $this->get(route('medicines.index'))->assertOk()->assertInertia(fn ($page) => $page->where('setup.canReceiveStock', false));
        $actor = $this->grantPermissions($this->actor('ca_supervisor'), ['medicines.manage.organisation', 'prices.publish.organisation', 'pricing.references.manage.organisation']);
        $this->selectBranch($actor);
        $this->actingAs($actor);
        $location = $this->location($actor);
        $panel = Panel::factory()->create([
            'organisation_id' => $actor->organisation_id,
            'code' => 'SYNTH-UNIFIED-PANEL',
        ]);

        $this->post(route('medicines.store'), [
            'code' => 'UNIFIED-MED',
            'display_name' => 'Synthetic Unified Medicine',
            'generic_name' => 'Synthetic active ingredient',
            'category' => 'Synthetic category',
            'group_name' => 'Synthetic group',
            'strength_text' => '10 mg',
            'dosage_form' => 'tablet',
            'order_unit' => 'tablet',
            'default_dosage_amount' => '1',
            'default_dosage_unit' => 'tablet',
            'default_instruction' => 'After food',
            'route' => 'oral',
            'manufacturer' => 'Synthetic Manufacturer',
            'expected_branch_id' => $this->branch->id,
            'sku' => [
                'sku_code' => 'UNIFIED-MED-SKU',
                'barcode' => 'SYNTH-BARCODE-001',
                'pack_size' => '10',
                'purchase_unit' => 'box',
                'stock_unit' => 'tablet',
                'dispensing_unit' => 'tablet',
                'unit_conversion' => '10',
            ],
            'prices' => ['self_pay_sen' => 250],
            'batch' => [
                'batch_number' => 'SYNTH-BATCH-001',
                'expiry_date' => now()->addYear()->toDateString(),
            ],
            'opening_stock' => [[
                'branch_id' => $this->branch->id,
                'location_public_id' => $location->public_id,
                'quantity' => '20',
                'unit_cost_sen' => 100,
            ]],
        ])->assertRedirect(route('medicines.index'));

        $medicine = MedicineCatalogueItem::query()->where('code', 'UNIFIED-MED')->sole();
        $sku = InventorySku::query()->where('sku_code', 'UNIFIED-MED-SKU')->sole();
        $this->assertSame($medicine->id, DB::table('medicine_catalogue_inventory_skus')
            ->where('medicine_catalogue_item_id', $medicine->id)->value('medicine_catalogue_item_id'));
        $this->assertSame($sku->id, DB::table('medicine_catalogue_inventory_skus')
            ->where('medicine_catalogue_item_id', $medicine->id)->value('inventory_sku_id'));
        $this->assertSame(1, InventoryItem::query()->where('code', 'UNIFIED-MED')->count());
        $this->assertDatabaseHas('stock_movements', [
            'movement_type' => 'opening_balance',
            'quantity' => '20.000',
            'unit_cost_sen' => 100,
        ]);
        $this->assertDatabaseHas('price_books', [
            'scope_key' => 'organisation',
            'price_tier' => 'self_pay',
        ]);
        // Panel prices are not saved from this form (owner decision 27): no Panel price book appears, and a save that
        // carries a Panel price is refused whole.
        $this->assertDatabaseMissing('price_books', ['price_tier' => 'panel']);
        $this->post(route('medicines.store'), [
            'code' => 'UNIFIED-MED-PANEL',
            'display_name' => 'Synthetic panel-priced medicine',
            'order_unit' => 'tablet',
            'expected_branch_id' => $this->branch->id,
            'prices' => ['self_pay_sen' => 250, 'panel_default_sen' => 200, 'panel_overrides' => [['panel_id' => $panel->id, 'amount_sen' => 175]]],
        ])->assertSessionHasErrors('prices');
        $this->assertDatabaseMissing('medicine_catalogue_items', ['code' => 'UNIFIED-MED-PANEL']);
        $this->assertSame('Synthetic category', $medicine->category);
        // Run test (owner, 21 Dec 2026): the product card's average cost tile shows only to those who may see cost.
        $this->get(route('medicines.index', ['search' => 'UNIFIED-MED']))->assertInertia(fn ($page) => $page
            ->where('medicines.data.0.stock.skuCode', 'UNIFIED-MED-SKU')->where('medicines.data.0.stock.averageCostMilliSen', null));
        $this->actingAs($this->grantPermissions($actor, ['inventory.cost.view.organisation']));
        $this->get(route('medicines.index', ['search' => 'UNIFIED-MED']))->assertInertia(fn ($page) => $page
            ->where('medicines.data.0.stock.averageCostMilliSen', 100000));
    }

    public function test_catalogue_creation_reuses_an_existing_inventory_sku_without_duplicating_it(): void
    {
        $actor = $this->actor('administrator'); // Roles review (30 Nov 2026): the catalogue editor.
        $this->selectBranch($actor);
        $item = app(InventoryReferenceAdministrationService::class)->createItem($actor, [
            'code' => 'REUSE-MED',
            'generic_name' => 'Synthetic reusable ingredient',
            'brand_name' => 'Synthetic reusable medicine',
        ]);
        $sku = app(InventoryReferenceAdministrationService::class)->createSku($actor, $item, [
            'sku_code' => 'REUSE-MED-SKU',
            'pack_size' => '1',
            'purchase_unit' => 'tablet',
            'stock_unit' => 'tablet',
            'dispensing_unit' => 'tablet',
            'unit_conversion' => '1',
        ]);

        $this->actingAs($actor);
        $this->getJson(route('medicines.inventory-skus', ['query' => 'REUSE-MED']))
            ->assertOk()->assertJsonPath('data.0.value', $sku->public_id);
        $this->post(route('medicines.store'), [
            'code' => 'REUSE-MED',
            'display_name' => 'Synthetic reusable medicine',
            'order_unit' => 'tablet',
            'inventory_sku_public_id' => $sku->public_id,
        ])->assertRedirect(route('medicines.index'));

        $this->assertSame(1, InventoryItem::query()->where('code', 'REUSE-MED')->count());
        $this->assertSame(1, InventorySku::query()->where('sku_code', 'REUSE-MED-SKU')->count());
        $this->assertDatabaseHas('medicine_catalogue_inventory_skus', [
            'medicine_catalogue_item_id' => MedicineCatalogueItem::query()->where('code', 'REUSE-MED')->value('id'),
            'inventory_sku_id' => $sku->id,
        ]);
    }

    public function test_medicine_edit_rejects_duplicate_opening_stock_locations_before_posting_movements(): void
    {
        // Roles review (owner, 30 Nov 2026): see the first test; a CA Supervisor given the catalogue permissions directly.
        $actor = $this->grantPermissions($this->actor('ca_supervisor'), ['medicines.manage.organisation', 'prices.publish.organisation', 'pricing.references.manage.organisation']);
        $this->selectBranch($actor);
        $this->actingAs($actor);
        $location = $this->location($actor);
        $item = app(InventoryReferenceAdministrationService::class)->createItem($actor, [
            'code' => 'DUPLICATE-ROW-MED',
            'generic_name' => 'Synthetic duplicate-row ingredient',
            'brand_name' => 'Synthetic duplicate-row medicine',
        ]);
        $sku = app(InventoryReferenceAdministrationService::class)->createSku($actor, $item, [
            'sku_code' => 'DUPLICATE-ROW-MED-SKU',
            'pack_size' => '1',
            'purchase_unit' => 'unit',
            'stock_unit' => 'unit',
            'dispensing_unit' => 'unit',
            'unit_conversion' => '1',
        ]);

        $this->post(route('medicines.store'), [
            'code' => 'DUPLICATE-ROW-MED',
            'display_name' => 'Synthetic duplicate-row medicine',
            'order_unit' => 'unit',
            'inventory_sku_public_id' => $sku->public_id,
        ])->assertRedirect(route('medicines.index'));
        $medicine = MedicineCatalogueItem::query()
            ->where('code', 'DUPLICATE-ROW-MED')
            ->sole();

        $this->from(route('medicines.index'))
            ->patch(route('medicines.update', $medicine->public_id), [
                'expected_branch_id' => $this->branch->id,
                'batch' => [
                    'batch_number' => 'DUPLICATE-ROW-BATCH',
                    'expiry_date' => now()->addYear()->toDateString(),
                ],
                'opening_stock' => [
                    [
                        'branch_id' => $this->branch->id,
                        'location_public_id' => $location->public_id,
                        'quantity' => '1',
                    ],
                    [
                        'branch_id' => $this->branch->id,
                        'location_public_id' => $location->public_id,
                        'quantity' => '1',
                    ],
                ],
            ])
            ->assertSessionHasErrors('opening_stock.1.location_public_id');

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_medicine_edit_setup_loads_and_updates_all_saved_sections(): void
    {
        $actor = $this->actor('administrator'); // Roles review (30 Nov 2026): the catalogue editor.
        $this->selectBranch($actor);
        $this->actingAs($actor);

        $this->post(route('medicines.store'), [
            'code' => 'EDIT-MED',
            'display_name' => 'Synthetic editable medicine',
            'generic_name' => 'Synthetic edit ingredient',
            'category' => 'Synthetic category',
            'order_unit' => 'tablet',
            'expected_branch_id' => $this->branch->id,
            'sku' => [
                'sku_code' => 'EDIT-MED-SKU',
                'barcode' => 'EDIT-BARCODE-1',
                'pack_size' => '1',
                'purchase_unit' => 'tablet',
                'stock_unit' => 'tablet',
                'dispensing_unit' => 'tablet',
                'unit_conversion' => '1',
            ],
            'prices' => ['self_pay_sen' => 100],
        ])->assertRedirect(route('medicines.index'));

        $medicine = MedicineCatalogueItem::query()->where('code', 'EDIT-MED')->sole();
        $sku = InventorySku::query()->where('sku_code', 'EDIT-MED-SKU')->sole();
        // The Panel price is put in place the way an approved proposal leaves it (owner decision 27).
        $editCharge = ChargeDefinition::query()->where('medicine_catalogue_item_id', $medicine->id)->sole();
        $panelBook = app(PricingReferenceAdministrationService::class)->createPriceBook($actor, null, ['name' => 'Panel', 'price_tier' => 'panel', 'panel_id' => null]);
        PanelPriceFixture::insert($panelBook, $editCharge, 120, $actor);

        $this->getJson(route('medicines.setup', $medicine->public_id))
            ->assertOk()
            ->assertJsonPath('medicine.category', 'Synthetic category')
            ->assertJsonPath('sku.public_id', $sku->public_id)
            ->assertJsonPath('sku.barcode', 'EDIT-BARCODE-1')
            ->assertJsonPath('prices.self_pay_rm', '1.00')
            ->assertJsonPath('prices.panel_default_rm', '1.20');

        $this->patch(route('medicines.update', $medicine->public_id), [
            'category' => 'Synthetic updated category',
            'expected_branch_id' => $this->branch->id,
            'sku' => ['barcode' => 'EDIT-BARCODE-2'],
            'prices' => ['self_pay_sen' => 150],
        ])->assertRedirect(route('medicines.index'));

        $this->assertSame('Synthetic updated category', $medicine->fresh()->category);
        $this->assertSame('EDIT-BARCODE-2', $sku->fresh()->barcode);

        $this->get(route('medicines.index'))->assertInertia(fn ($page) => $page
            ->where('medicines.data.0.selfPayAmountRm', '1.50')
            ->where('medicines.data.0.panelDefaultAmountRm', '1.20'));
        $this->assertDatabaseHas('price_entries', [
            'price_book_id' => PriceBook::query()->where('scope_key', 'organisation')->value('id'),
            'charge_definition_id' => DB::table('charge_definitions')
                ->where('medicine_catalogue_item_id', $medicine->id)->value('id'),
            'unit_price_sen' => 150,
            'version' => 2,
        ]);
    }

    public function test_director_can_create_medicine_and_publish_price_with_ordinary_role_permissions(): void
    {
        $director = $this->actor('director');
        $this->selectBranch($director);

        $medicine = app(UnifiedCatalogueSetupService::class)->createMedicine($director, [
            'code' => 'DIRECTOR-PRICED-MED',
            'display_name' => 'Synthetic Director priced medicine',
            'order_unit' => 'tablet',
            'prices' => ['self_pay_sen' => 250],
            'expected_branch_id' => $this->branch->id,
        ]);

        $this->assertDatabaseHas('medicine_catalogue_items', ['id' => $medicine->id, 'code' => 'DIRECTOR-PRICED-MED']);
        $this->assertDatabaseHas('inventory_items', ['organisation_id' => $director->organisation_id, 'code' => 'DIRECTOR-PRICED-MED']);
        $this->assertDatabaseHas('inventory_skus', ['organisation_id' => $director->organisation_id, 'sku_code' => 'DIRECTOR-PRICED-MED']);
        $charge = ChargeDefinition::query()->where('organisation_id', $director->organisation_id)
            ->where('medicine_catalogue_item_id', $medicine->id)->sole();
        $book = PriceBook::query()->where('organisation_id', $director->organisation_id)
            ->where('scope_key', 'organisation')->where('price_tier', 'self_pay')->sole();
        $this->assertDatabaseHas('price_entries', [
            'charge_definition_id' => $charge->id,
            'price_book_id' => $book->id,
            'unit_price_sen' => 250,
            'version' => 1,
        ]);
    }

    public function test_price_publication_failure_rolls_back_the_entire_medicine_setup(): void
    {
        $director = $this->actor('director');
        $director->roles()->firstOrFail()->revokePermissionTo('prices.publish.organisation');
        $this->selectBranch($director);

        try {
            app(UnifiedCatalogueSetupService::class)->createMedicine($director, [
                'code' => 'ROLLBACK-MED',
                'display_name' => 'Synthetic rollback medicine',
                'order_unit' => 'tablet',
                'prices' => ['self_pay_sen' => 250],
                'expected_branch_id' => $this->branch->id,
            ]);
            $this->fail('A user without price publication authority published a price.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('medicine_catalogue_items', ['code' => 'ROLLBACK-MED']);
            $this->assertDatabaseMissing('inventory_items', ['code' => 'ROLLBACK-MED']);
            $this->assertDatabaseMissing('inventory_skus', ['sku_code' => 'ROLLBACK-MED']);
            $this->assertSame(0, PriceBook::query()->where('scope_key', 'organisation')->count());
        }
    }

    public function test_catalogue_dropdown_options_are_persisted_and_authorised(): void
    {
        $director = $this->actor('director');
        $this->actingAs($director);

        $this->postJson(route('catalogue-options.store', 'medicine_category'), [
            'label' => 'Synthetic respiratory category',
        ])->assertCreated()->assertJsonPath('data.value', 'Synthetic respiratory category');
        $this->getJson(route('catalogue-options.index', [
            'type' => 'medicine_category',
            'query' => 'respiratory',
        ]))->assertOk()->assertJsonPath('data.0.label', 'Synthetic respiratory category');

        $this->actingAs($director);
        $this->postJson(route('catalogue-setup.suppliers.store'), [
            'code' => 'SYNTH-INLINE-SUPPLIER',
            'name' => 'Synthetic Inline Supplier',
        ])->assertCreated()->assertJsonPath('data.code', 'SYNTH-INLINE-SUPPLIER');
        $this->postJson(route('catalogue-setup.locations.store'), [
            'branch_id' => $this->branch->id,
            'code' => 'SYNTH-INLINE-LOCATION',
            'name' => 'Synthetic Inline Location',
            'type' => 'medical_stock',
        ])->assertCreated()->assertJsonPath('data.name', 'Synthetic Inline Location');
        $this->assertDatabaseHas('inventory_suppliers', [
            'organisation_id' => $director->organisation_id,
            'code' => 'SYNTH-INLINE-SUPPLIER',
        ]);
        $this->assertDatabaseHas('inventory_locations', [
            'organisation_id' => $director->organisation_id,
            'branch_id' => $this->branch->id,
            'code' => 'SYNTH-INLINE-LOCATION',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'inventory.supplier.created',
            'actor_user_id' => $director->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'inventory_location.created',
            'actor_user_id' => $director->id,
        ]);

        $technicalAdmin = $this->actor('technical_admin');
        $this->actingAs($technicalAdmin);
        $this->postJson(route('catalogue-setup.suppliers.store'), [
            'code' => 'DENIED-SUPPLIER',
            'name' => 'Synthetic Denied Supplier',
        ])->assertForbidden();
        $this->postJson(route('catalogue-setup.locations.store'), [
            'branch_id' => $this->branch->id,
            'code' => 'DENIED-LOCATION',
            'name' => 'Synthetic Denied Location',
            'type' => 'medical_stock',
        ])->assertForbidden();
        $this->postJson(route('catalogue-options.store', 'medicine_category'), [
            'label' => 'Denied option',
        ])->assertForbidden();
        $this->assertDatabaseMissing('panels', ['code' => 'DENIED-PANEL']);
        $this->assertDatabaseMissing('catalogue_options', ['label' => 'Denied option']);
        $this->assertDatabaseMissing('inventory_suppliers', ['code' => 'DENIED-SUPPLIER']);
        $this->assertDatabaseMissing('inventory_locations', ['code' => 'DENIED-LOCATION']);
    }

    private function location(User $actor): InventoryLocation
    {
        return app(InventoryReferenceAdministrationService::class)->createLocation(
            $actor,
            $this->branch,
            null,
            ['code' => 'UNIFIED-LOCATION', 'name' => 'Synthetic Unified Location', 'type' => 'medical_stock'],
        );
    }
}
