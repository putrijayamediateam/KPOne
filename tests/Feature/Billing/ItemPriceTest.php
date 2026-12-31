<?php

namespace Tests\Feature\Billing;

use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Organisation\Models\Organisation;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Models\PriceEntry;
use App\Domain\Visit\Billing\Services\ItemPriceService;
use App\Domain\Visit\Billing\Services\PriceResolutionService;
use App\Domain\Visit\Billing\Services\PricingReferenceAdministrationService;
use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Clinical\ClinicalTestCase;
use Tests\Support\PanelPriceFixture;

/** Owner, 28 Dec 2026: every price of an item is on the item in Product & service, changed there by four roles at once. */
class ItemPriceTest extends ClinicalTestCase
{
    private User $officer;

    private Panel $alpha;

    private Panel $beta;

    protected function setUp(): void
    {
        // The staff and branch must exist from the day the date tests travel to, whatever day the suite runs.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-28 09:00', 'Asia/Kuala_Lumpur'));
        parent::setUp();
        $this->officer = $this->actor('panel_officer');
        $this->selectBranch($this->officer);
        $this->alpha = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'code' => 'ALPHA', 'name' => 'Alpha Panel']);
        $this->beta = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'code' => 'BETA', 'name' => 'Beta Panel']);
    }

    private function medicine(string $code = 'SYNTH-MED'): MedicineCatalogueItem
    {
        return MedicineCatalogueItem::factory()->create(['organisation_id' => $this->organisation->id, 'code' => $code, 'display_name' => 'Synthetic '.$code,
            'order_unit' => 'tablet', 'is_active' => true, 'created_by_user_id' => $this->officer->id, 'updated_by_user_id' => $this->officer->id]);
    }

    /**
     * @param  array<string, array{0: int, 1?: int}>  $amounts
     * @return array<string, mixed>
     */
    private function body(array $amounts, ?string $date = null, ?bool $billable = null): array
    {
        return ['expected_branch_id' => $this->branch->id, 'date' => $date ?? now($this->branch->timezone)->toDateString(), 'billable' => $billable,
            'amounts' => array_map(fn (string $key, array $row): array => ['key' => $key, 'sen' => $row[0], 'version' => $row[1] ?? 0], array_keys($amounts), $amounts)];
    }

    /** @return array<string, array{0: int, 1?: int}> */
    private function all(int $self = 100, int $cost = 40, int $panel = 120): array
    {
        return ['self_pay' => [$self], 'cost' => [$cost], 'panel:'.$this->alpha->id => [$panel], 'panel:'.$this->beta->id => [$panel]];
    }

    /** @return array<string, mixed> */
    private function card(MedicineCatalogueItem $medicine): array
    {
        return app(ItemPriceService::class)->cards($this->officer, $this->branch, collect([$medicine]))['medicine:'.$medicine->id];
    }

    private function billed(MedicineCatalogueItem $medicine, ?int $panelId): ?int
    {
        $charge = ChargeDefinition::query()->where('medicine_catalogue_item_id', $medicine->id)->sole();
        $books = PriceBook::query()->where('organisation_id', $this->organisation->id)->where('is_active', true)->orderBy('id')->get();

        return app(PriceResolutionService::class)->select($books, PriceEntry::query()->where('effective_at', '<=', now()->utc())->get(), $charge, $panelId !== null, $panelId, $this->branch->id)?->unit_price_sen;
    }

    public function test_the_four_roles_open_both_lists_and_change_every_price_and_nobody_else_does(): void
    {
        foreach (['director', 'finance_officer', 'panel_officer', 'administrator'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $medicine = $this->medicine('MED-'.strtoupper($role));
            $edits = in_array($role, ['director', 'administrator'], true);
            $this->get('/clinical-services')->assertOk()->assertInertia(fn ($page) => $page->where('canEditItem', $edits)->where('consultation.checks', ['no_charge']));
            $this->get('/medicines')->assertOk()->assertInertia(fn ($page) => $page->where('canEditItem', $edits));
            $this->post('/item-prices/medicine:'.$medicine->public_id, $this->body($this->all()))->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame(100, $this->billed($medicine, null), $role);
            $this->assertSame(120, $this->billed($medicine, $this->alpha->id), $role);
            if (! $edits) {
                $this->post('/medicines', [])->assertForbidden();
                $this->post("/medicines/{$medicine->public_id}/deactivate")->assertForbidden();
            }
        }
        $medicine = $this->medicine('MED-CA');
        foreach (['ca', 'ca_supervisor', 'resident_doctor', 'branch_manager', 'store_admin'] as $role) {
            $this->selectBranch($this->actor($role));
            $this->get('/medicines')->assertForbidden();
            $this->post('/item-prices/medicine:'.$medicine->public_id, $this->body($this->all()))->assertForbidden();
        }
    }

    public function test_a_change_starts_at_once_and_a_later_date_starts_at_midnight_branch_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-28 10:00', $this->branch->timezone));
        $medicine = $this->medicine();
        $url = '/item-prices/medicine:'.$medicine->public_id;
        $this->post($url, $this->body($this->all()))->assertSessionHasNoErrors();
        $this->post($url, $this->body(['self_pay' => [150, 1]], '2027-01-01'))->assertSessionHasNoErrors();
        $this->assertSame(100, $this->billed($medicine, null));
        $card = $this->card($medicine);
        $this->assertSame(['sen' => 150, 'label' => '1 Jan 2027'], $card['clinic'][0]['later']);
        $this->assertSame(60, $card['margin']);
        $this->assertSame([], $card['checks']);
        $this->assertSame('scheduled', $card['history'][0]['status']);

        $this->travelTo(CarbonImmutable::parse('2027-01-01 00:01', $this->branch->timezone));
        $this->assertSame(150, $this->billed($medicine, null));

        // A price saved now replaces one that was going to start later.
        $this->post($url, $this->body(['self_pay' => [170, 2]], '2027-02-01'))->assertSessionHasNoErrors();
        $this->post($url, $this->body(['self_pay' => [160, 3]]))->assertSessionHasNoErrors();
        $this->travelTo(CarbonImmutable::parse('2027-02-02 09:00', $this->branch->timezone));
        $this->assertSame(160, $this->billed($medicine, null));
        $this->assertNull($this->card($medicine)['clinic'][0]['later']);
        $this->post($url, $this->body(['self_pay' => [180, 4]], '2027-02-01'))->assertSessionHasErrors('date');
        $this->assertSame(7, DB::table('audit_logs')->where('event', 'billing.price_published')->count());
    }

    public function test_every_panel_needs_a_price_and_a_stale_version_changes_nothing(): void
    {
        $medicine = $this->medicine();
        $url = '/item-prices/medicine:'.$medicine->public_id;
        $amounts = $this->all();
        unset($amounts['panel:'.$this->beta->id]);
        $this->post($url, $this->body($amounts))->assertSessionHasErrors('panel:'.$this->beta->id);
        $this->assertDatabaseCount('price_entries', 0);
        $this->assertDatabaseCount('charge_definitions', 0);

        $this->post($url, $this->body($this->all()))->assertSessionHasNoErrors();
        $this->post($url, $this->body(['self_pay' => [110, 1], 'cost' => [50, 0]]))->assertSessionHasErrors('price');
        $this->assertSame(100, $this->billed($medicine, null));

        // A Panel added later has no price: the item waits in Prices to check, and a bill for that Panel is refused, never guessed.
        $gamma = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'code' => 'GAMMA', 'name' => 'Gamma Panel']);
        $this->assertSame(['no_panel'], $this->card($medicine)['checks']);
        $this->assertNull($this->billed($medicine, $gamma->id));
        $this->get('/medicines?attention=1')->assertInertia(fn ($page) => $page->where('attention', 1)->where('medicines.data.0.publicId', $medicine->public_id));
        $this->post($url, $this->body(['panel:'.$gamma->id => [90]]))->assertSessionHasNoErrors();
        $this->get('/medicines')->assertInertia(fn ($page) => $page->where('attention', 0));
    }

    public function test_checks_flag_a_self_pay_price_below_cost_a_free_price_and_an_item_switched_off_for_billing(): void
    {
        $medicine = $this->medicine();
        $url = '/item-prices/medicine:'.$medicine->public_id;
        $this->post($url, $this->body($this->all(self: 30, cost: 40, panel: 0), billable: false))->assertSessionHasNoErrors();
        $this->assertSame(['charge_inactive', 'zero_price', 'below_cost'], $this->card($medicine)['checks']);
        $this->post($url, $this->body([], billable: true))->assertSessionHasNoErrors();
        $this->assertTrue($this->card($medicine)['billable']);
        $this->get('/medicines')->assertInertia(fn ($page) => $page->where('attention', 1));
    }

    public function test_the_consultation_and_a_service_are_priced_the_same_way(): void
    {
        $amounts = $this->all();
        $this->post('/item-prices/consultation', $this->body($amounts))->assertSessionHasErrors('price');
        unset($amounts['cost']);
        $this->post('/item-prices/consultation', $this->body($amounts))->assertSessionHasNoErrors();
        $this->get('/clinical-services')->assertInertia(fn ($page) => $page->where('consultation.clinic.0.sen', 100)->has('consultation.clinic', 1)->where('consultation.checks', []));
        $this->get('/clinical-services?status=inactive')->assertInertia(fn ($page) => $page->where('consultation', null));
        $service = ClinicalServiceCatalogueItem::factory()->create(['organisation_id' => $this->organisation->id, 'is_active' => true]);
        $this->post('/item-prices/service:'.$service->public_id, $this->body($this->all()))->assertSessionHasNoErrors();
        $this->get('/clinical-services?selected='.$service->public_id)->assertInertia(fn ($page) => $page->where('services.data.0.prices.clinic.1.sen', 40)->where('attention', 0));
    }

    public function test_a_new_medicine_is_added_with_its_cost_and_every_panel_price(): void
    {
        $this->selectBranch($this->actor('administrator'));
        $body = ['code' => 'NEW-MED', 'display_name' => 'Synthetic new medicine', 'order_unit' => 'tablet', 'expected_branch_id' => $this->branch->id,
            'prices' => ['self_pay_sen' => 100, 'cost_sen' => 40, 'panels' => [$this->alpha->id => 120, $this->beta->id => null]]];
        $this->post('/medicines', $body)->assertSessionHasErrors('prices.panels');
        $this->assertDatabaseMissing('medicine_catalogue_items', ['code' => 'NEW-MED']);
        $body['prices']['panels'][$this->beta->id] = 0;
        $this->post('/medicines', $body)->assertSessionHasNoErrors();
        $card = $this->card(MedicineCatalogueItem::query()->where('code', 'NEW-MED')->sole());
        $this->assertSame([100, 40, 120, 0], [...array_column($card['clinic'], 'sen'), ...array_column($card['panels'], 'sen')]);
        $this->assertSame(['zero_price'], $card['checks']);
    }

    public function test_another_organisation_cannot_be_priced(): void
    {
        $medicine = $this->medicine();
        $clinic = Organisation::query()->create(['name' => 'Other clinic', 'code' => 'OTHER', 'is_active' => true]);
        $person = User::factory()->create(['organisation_id' => $clinic->id]);
        $other = MedicineCatalogueItem::factory()->create(['organisation_id' => $clinic->id, 'created_by_user_id' => $person->id, 'updated_by_user_id' => $person->id]);
        $this->assertNotSame($medicine->organisation_id, $other->organisation_id);
        $this->post('/item-prices/medicine:'.$other->public_id, $this->body($this->all()))->assertNotFound();
        $this->post('/item-prices/medicine:'.$medicine->public_id, $this->body(['panel:999999' => [5], ...$this->all()]))->assertSessionHasErrors('price');
    }

    public function test_the_migration_keeps_what_each_panel_pays_and_leaves_one_price_for_all_branches(): void
    {
        $references = app(PricingReferenceAdministrationService::class);
        $administrator = $this->actor('administrator');
        $prices = [];
        foreach (['BOTH', 'BRANCH', 'OWN', 'LATER'] as $code) {
            $prices[$code] = $references->createMedicineCharge($administrator, $medicines[$code] = $this->medicine($code), ['code' => $code, 'display_name' => $code]);
        }
        $clinic = $references->createPriceBook($administrator, null, ['name' => 'Clinic']);
        $branch = $references->createPriceBook($administrator, $this->branch, ['name' => 'Branch']);
        $default = $references->createPriceBook($administrator, null, ['name' => 'Default', 'price_tier' => 'panel']);
        $own = $references->createPriceBook($administrator, null, ['name' => 'Alpha', 'price_tier' => 'panel', 'panel_id' => $this->alpha->id]);
        PanelPriceFixture::insert($clinic, $prices['BOTH'], 100, $administrator);
        PanelPriceFixture::insert($branch, $prices['BOTH'], 111, $administrator);
        PanelPriceFixture::insert($branch, $prices['BRANCH'], 222, $administrator);
        foreach ($prices as $charge) {
            PanelPriceFixture::insert($default, $charge, 500, $administrator);
        }
        PanelPriceFixture::insert($own, $prices['OWN'], 450, $administrator);
        foreach ([[$default, $prices['BOTH'], 550], [$own, $prices['LATER'], 480]] as [$book, $charge, $sen]) {
            $entry = new PriceEntry;
            $entry->forceFill(['organisation_id' => $this->organisation->id, 'price_book_id' => $book->id, 'charge_definition_id' => $charge->id, 'unit_price_sen' => $sen,
                'version' => 1 + (int) PriceEntry::query()->where('price_book_id', $book->id)->where('charge_definition_id', $charge->id)->max('version'),
                'effective_at' => now()->addDays(3)->utc(), 'published_by_user_id' => $administrator->id])->save();
        }

        (require database_path('migrations/2026_12_28_400100_put_item_prices_in_product_and_service.php'))->up();

        $this->assertSame(100, $this->billed($medicines['BOTH'], null));
        $this->assertSame(222, $this->billed($medicines['BRANCH'], null));
        $this->assertSame([500, 450, 500], [$this->billed($medicines['BOTH'], $this->alpha->id), $this->billed($medicines['OWN'], $this->alpha->id), $this->billed($medicines['LATER'], $this->alpha->id)]);
        $this->assertSame(500, $this->billed($medicines['OWN'], $this->beta->id));
        $this->assertFalse(PriceBook::query()->findOrFail($branch->id)->is_active);
        $this->assertFalse(PriceBook::query()->findOrFail($default->id)->is_active);
        $this->travel(4)->days();
        $this->assertSame(550, $this->billed($medicines['BOTH'], $this->beta->id));
        $this->assertSame(480, $this->billed($medicines['LATER'], $this->alpha->id));
        $this->assertSame(500, $this->billed($medicines['LATER'], $this->beta->id));
    }
}
