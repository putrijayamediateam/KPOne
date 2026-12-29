<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Services\ClinicalServiceCatalogueAdministrationService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\Organisation;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Models\PriceEntry;
use App\Domain\Visit\Billing\Services\PricingReferenceAdministrationService;
use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Tests\Support\PanelPriceFixture;

class ClinicalServiceCatalogueControllerTest extends ClinicalTestCase
{
    public function test_every_route_requires_the_organisation_permission(): void
    {
        $service = app(ClinicalServiceCatalogueAdministrationService::class)->create($this->actor('director'), $this->attributes());

        foreach (['resident_doctor', 'ca', 'ca_supervisor', 'panel_officer', 'finance_officer', 'technical_admin'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->actingAs($actor);

            // Owner, 28 Dec 2026: the Finance and Panel Officers open the list to change its prices, nothing else.
            $this->get(route('clinical-services.index'))->assertStatus(in_array($role, ['panel_officer', 'finance_officer'], true) ? 200 : 403);
            $this->get(route('clinical-services.edit-setup', $service))->assertForbidden();
            $this->post(route('clinical-services.store'), $this->attributes())->assertForbidden();
            $this->patch(route('clinical-services.update', $service), ['display_name' => 'Denied update'])->assertForbidden();
            $this->post(route('clinical-services.deactivate', $service))->assertForbidden();
            $this->post(route('clinical-services.activate', $service))->assertForbidden();
        }

        $this->assertSame('Synthetic governed clinical service', $service->refresh()->display_name);
        $this->assertTrue($service->is_active);
    }

    public function test_happy_path_lists_creates_updates_and_toggles_a_clinical_service(): void
    {
        $director = $this->actor('director');
        $this->selectBranch($director);
        $this->actingAs($director);

        $this->get(route('clinical-services.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('ClinicalService/Index'));

        $this->post(route('clinical-services.store'), $this->attributes(['code' => 'HTTP-SVC']))
            ->assertRedirect(route('clinical-services.index'));
        $service = ClinicalServiceCatalogueItem::query()->where('code', 'HTTP-SVC')->sole();
        $this->assertSame($director->organisation_id, $service->organisation_id);

        $this->patch(route('clinical-services.update', $service), ['display_name' => 'HTTP updated service'])
            ->assertRedirect(route('clinical-services.index'));
        $this->assertSame('HTTP updated service', $service->refresh()->display_name);

        $this->post(route('clinical-services.deactivate', $service))->assertRedirect(route('clinical-services.index'));
        $this->assertFalse($service->refresh()->is_active);
        // The strip counts the whole catalogue, whatever the search filters out.
        $this->get(route('clinical-services.index', ['search' => 'no such service']))->assertInertia(fn ($page) => $page
            ->has('services.data', 0)->where('counts.all', 1)->where('counts.active', 0)->where('counts.inactive', 1));

        $this->post(route('clinical-services.activate', $service))->assertRedirect(route('clinical-services.index'));
        $this->assertTrue($service->refresh()->is_active);
    }

    public function test_edit_setup_loads_current_prices_and_updates_them_as_new_versions(): void
    {
        // Roles review (owner, 30 Nov 2026): the Administrator, not the CA Supervisor, edits the catalogue and its prices.
        $actor = $this->actor('administrator');
        $this->selectBranch($actor);
        $this->actingAs($actor);
        $panel = Panel::factory()->create([
            'organisation_id' => $actor->organisation_id,
            'code' => 'EDIT-SERVICE-PANEL',
            'name' => 'Synthetic Edit Service Panel',
        ]);
        $this->post(route('clinical-services.store'), [
            ...$this->attributes(['code' => 'EDIT-PRICED-SVC']),
            'expected_branch_id' => $this->branch->id,
            'prices' => ['self_pay_sen' => 100, 'panels' => [$panel->id => 110]],
        ])->assertRedirect(route('clinical-services.index'));
        $service = ClinicalServiceCatalogueItem::query()
            ->where('code', 'EDIT-PRICED-SVC')
            ->sole();
        // Panel prices are not saved from this form (owner decision 27): they are put in place the way an approved
        // proposal leaves them.
        $charge = ChargeDefinition::query()->where('clinical_service_catalogue_item_id', $service->id)->sole();
        $references = app(PricingReferenceAdministrationService::class);
        $defaultBook = $references->createPriceBook($actor, null, ['name' => 'Panel', 'price_tier' => 'panel', 'panel_id' => null]);
        $ownBook = PriceBook::query()->where('scope_key', 'panel:'.$panel->id)->sole();
        PanelPriceFixture::insert($defaultBook, $charge, 120, $actor);

        $this->get(route('clinical-services.edit-setup', $service))
            ->assertOk()
            ->assertJsonPath('service.code', 'EDIT-PRICED-SVC')
            ->assertJsonMissingPath('prices');

        $this->patch(route('clinical-services.update', $service), [
            'expected_branch_id' => $this->branch->id,
            'prices' => ['self_pay_sen' => 150],
        ])->assertRedirect(route('clinical-services.index'));
        $selfPayBook = PriceBook::query()->where('scope_key', 'organisation')->sole();
        $panelDefaultBook = PriceBook::query()->where('scope_key', 'panel:default')->sole();
        $overrideBook = PriceBook::query()->where('scope_key', 'panel:'.$panel->id)->sole();

        $this->assertDatabaseHas('price_entries', [
            'charge_definition_id' => $charge->id,
            'price_book_id' => $selfPayBook->id,
            'unit_price_sen' => 150,
            'version' => 2,
        ]);
        $this->assertDatabaseHas('price_entries', [
            'charge_definition_id' => $charge->id,
            'price_book_id' => $panelDefaultBook->id,
            'unit_price_sen' => 120,
            'version' => 1,
        ]);
        $this->assertDatabaseHas('price_entries', [
            'charge_definition_id' => $charge->id,
            'price_book_id' => $overrideBook->id,
            'unit_price_sen' => 110,
            'version' => 1,
        ]);
        $this->assertSame(4, PriceEntry::query()->where('charge_definition_id', $charge->id)->count());

        // A save that carries a changed Panel price is refused whole; nothing is written.
        $this->patch(route('clinical-services.update', $service), [
            'expected_branch_id' => $this->branch->id,
            'prices' => ['self_pay_sen' => 160, 'panel_default_sen' => 125],
        ])->assertSessionHasErrors('prices');
        $this->assertSame(4, PriceEntry::query()->where('charge_definition_id', $charge->id)->count());

        $this->get(route('clinical-services.index'))->assertInertia(fn ($page) => $page
            ->where('services.data.0.selfPayAmountRm', '1.50')->missing('services.data.0.panelDefaultAmountRm'));
    }

    public function test_a_foreign_organisation_service_is_not_found(): void
    {
        $director = $this->actor('director');
        $this->selectBranch($director);
        $this->actingAs($director);

        $foreignOrganisationDirector = $this->foreignOrganisationDirector();
        $foreignService = app(ClinicalServiceCatalogueAdministrationService::class)->create($foreignOrganisationDirector, $this->attributes(['code' => 'FOREIGN-HTTP']));

        $this->patch(route('clinical-services.update', $foreignService), ['display_name' => 'Cross tenant'])->assertNotFound();
        $this->get(route('clinical-services.edit-setup', $foreignService))->assertNotFound();
    }

    /** @return array<string, mixed> */
    private function attributes(array $overrides = []): array
    {
        return [
            'code' => 'SVC-'.strtoupper(bin2hex(random_bytes(4))),
            'display_name' => 'Synthetic governed clinical service',
            'order_unit' => 'session',
            ...$overrides,
        ];
    }

    private function foreignOrganisationDirector(): User
    {
        $organisation = new Organisation;
        $organisation->forceFill([
            'code' => 'FOREIGN-'.strtoupper(bin2hex(random_bytes(3))),
            'name' => 'Synthetic Foreign Organisation',
            'is_active' => true,
        ])->save();
        $branch = new Branch;
        $branch->forceFill([
            'organisation_id' => $organisation->id,
            'code' => 'FOREIGN',
            'name' => 'Synthetic Foreign Branch',
            'timezone' => 'Asia/Kuala_Lumpur',
            'is_active' => true,
        ])->save();

        return $this->actor('director', $branch);
    }
}
