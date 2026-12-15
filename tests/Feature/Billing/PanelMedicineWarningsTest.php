<?php

namespace Tests\Feature\Billing;

use App\Domain\Clinical\Models\ClinicalEncounter;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Models\PriceEntry;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineList;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineListService;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineMatch;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineWarnings;
use App\Domain\Visit\Billing\Services\BillingBuilderService;
use App\Domain\Visit\Models\Panel;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * PNL-MED-3 (owner, 15 Dec 2026): a Panel visit's medicines against the Panel's list in force on the visit date. Warns
 * only, never blocks and stores nothing; the doctor never sees an item price (PNL-26b). Synthetic data only.
 */
class PanelMedicineWarningsTest extends BillingTestCase
{
    private Panel $panel;

    private Visit $visit;

    private User $doctor;

    private ClinicalEncounter $encounter;

    /** @var array<string, MedicineCatalogueItem> */
    private array $medicines = [];

    protected function setUp(): void
    {
        parent::setUp();
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->encounter = $this->startEncounter($doctor, $visit, $queue);
        $this->doctor = $doctor;
        $this->panel = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'name' => 'Synthetic Care']);
        DB::table('visits')->where('id', $visit->id)->update(['coverage_type' => 'panel', 'panel_id' => $this->panel->id, 'coverage_panel_name_snapshot' => $this->panel->name]);
        $this->visit = $visit->refresh();

        foreach (['para' => 'Synthetic Paracetamol', 'vit' => 'Synthetic Vitamin', 'cream' => 'Synthetic Cream', 'other' => 'Synthetic Unlisted'] as $k => $name) {
            $this->medicines[$k] = MedicineCatalogueItem::factory()->create(['organisation_id' => $this->organisation->id, 'display_name' => $name, 'is_active' => true]);
        }
        $this->panelPrice($this->medicines['para'], 25);

        $list = $this->approvedList([
            'micare_hmo_max_qty' => "MiCare ID,Medicine name,Unit price (RM),Unit,Max qty,Max value (RM)\nSYN-001,Synthetic Paracetamol,0.15,TAB,20,2.00\n",
            'pmcare_limits' => "Code,Product name,Generic name,Unit,Max cost per unit (RM),Qty limit ordinary chronic,Qty limit ordinary non-chronic,Qty limit VIP chronic,Qty limit VIP non-chronic,Supplement,Status\nSYN-002,Synthetic Vitamin,,TAB,,,,,,Yes,\n",
            'aia_max_qty' => "Diagnosis,Diagnosis code,Medicine,Medicine code,Unit,Strength,Max unit price (RM),Max qty,Max per claim (RM)\nAcute bronchitis,J20,Synthetic Cream,SYN-003,TUBE,,,,\n",
        ]);
        $this->assertSame('approved', $list->status);
        foreach (['para' => 'SYN-001', 'vit' => 'SYN-002', 'cream' => 'SYN-003'] as $k => $code) {
            $match = new PanelMedicineMatch;
            $match->forceFill(['organisation_id' => $this->organisation->id, 'panel_id' => $this->panel->id, 'match_key' => PanelMedicineMatch::keyFor($code, 'x', null),
                'panel_name' => $code, 'kind' => 'medicine', 'medicine_catalogue_item_id' => $this->medicines[$k]->id, 'matched_by_user_id' => $this->doctor->id, 'lock_version' => 1])->save();
        }
        DB::table('encounter_diagnoses')->insert(['organisation_id' => $this->organisation->id, 'branch_id' => $this->visit->branch_id, 'clinical_encounter_id' => $this->encounter->id,
            'diagnosis_text' => 'Synthetic dermatitis', 'diagnosis_code' => 'L30', 'code_system' => 'ICD-10', 'is_primary' => true, 'position' => 1,
            'recorded_by_user_id' => $this->doctor->id, 'updated_by_user_id' => $this->doctor->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param array<string, string> $sheets */
    private function approvedList(array $sheets): PanelMedicineList
    {
        $officer = $this->actor('panel_officer');
        $finance = $this->actor('finance_officer');
        $this->selectBranch($officer, $this->branch);
        $this->selectBranch($finance, $this->branch);
        $service = app(PanelMedicineListService::class);
        $list = $service->create($officer, ['expected_branch_id' => $this->branch->id, 'panel' => $this->panel->id, 'month' => '2026-12', 'idempotency_key' => (string) Str::uuid()]);
        foreach ($sheets as $sheet => $csv) {
            $service->upload($officer, $list, ['expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version, 'sheet' => $sheet], UploadedFile::fake()->createWithContent($sheet.'.csv', $csv));
        }
        $service->submit($officer, $list, ['expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version]);

        return $service->approve($finance, $list, ['expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version, 'effective_from' => '2020-01-01']);
    }

    private function panelPrice(MedicineCatalogueItem $medicine, int $sen): void
    {
        $charge = new ChargeDefinition;
        $charge->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'code' => 'SYN-'.$medicine->id, 'type' => 'medicine', 'display_name' => $medicine->display_name,
            'unit' => 'tablet', 'source_key' => 'medicine:'.$medicine->id, 'medicine_catalogue_item_id' => $medicine->id])->save();
        $book = new PriceBook;
        $book->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'scope_key' => 'panel:default', 'name' => 'Synthetic Panel prices', 'currency' => 'MYR', 'price_tier' => 'panel', 'panel_id' => null])->save();
        $entry = new PriceEntry;
        $entry->forceFill(['organisation_id' => $this->organisation->id, 'price_book_id' => $book->id, 'charge_definition_id' => $charge->id, 'unit_price_sen' => $sen, 'version' => 1, 'effective_at' => now()->subMinute(), 'published_by_user_id' => $this->actor('finance_officer')->id])->save();
    }

    /** @return list<array{key: string, medicineId: int, quantity: string}> */
    private function lines(): array
    {
        return [
            ['key' => 'a', 'medicineId' => $this->medicines['para']->id, 'quantity' => '30'],
            ['key' => 'b', 'medicineId' => $this->medicines['vit']->id, 'quantity' => '1'],
            ['key' => 'c', 'medicineId' => $this->medicines['cream']->id, 'quantity' => '1'],
            ['key' => 'd', 'medicineId' => $this->medicines['other']->id, 'quantity' => '1'],
        ];
    }

    public function test_each_rule_warns_with_amounts_for_billing_and_without_for_the_doctor(): void
    {
        $warnings = app(PanelMedicineWarnings::class)->check($this->visit, $this->lines(), true);
        $this->assertSame([
            ['key' => 'a', 'rule' => 'quantity', 'text' => 'Synthetic Care: Synthetic Paracetamol, 30 given, limit 20.'],
            ['key' => 'a', 'rule' => 'price', 'text' => 'Synthetic Care: price RM 0.25 a unit, Synthetic Care pays up to RM 0.15.'],
            ['key' => 'a', 'rule' => 'claim', 'text' => 'Synthetic Care: this line is RM 7.50, Synthetic Care pays up to RM 2.00 a claim.'],
            ['key' => 'b', 'rule' => 'supplement', 'text' => 'Synthetic Care: Synthetic Vitamin is a supplement for Synthetic Care.'],
            ['key' => 'c', 'rule' => 'diagnosis', 'text' => 'Synthetic Care: Synthetic Cream is not listed for Synthetic dermatitis.'],
            ['key' => 'd', 'rule' => 'not_listed', 'text' => 'Synthetic Care: Synthetic Unlisted is not on Synthetic Care\'s list.'],
        ], $warnings);

        $doctor = app(PanelMedicineWarnings::class)->check($this->visit, $this->lines(), false);
        $this->assertSame(array_column($warnings, 'rule'), array_column($doctor, 'rule'));
        $this->assertStringNotContainsString('RM', implode(' ', array_column($doctor, 'text')));

        // Within the quantity and claim limits, and the diagnosis on the visit: only our higher price remains.
        DB::table('encounter_diagnoses')->update(['diagnosis_text' => 'Acute bronchitis', 'diagnosis_code' => 'J20']);
        $this->assertSame(['price'], array_column(app(PanelMedicineWarnings::class)->check($this->visit, [
            ['key' => 'a', 'medicineId' => $this->medicines['para']->id, 'quantity' => '5'],
            ['key' => 'c', 'medicineId' => $this->medicines['cream']->id, 'quantity' => '1'],
        ], true), 'rule'));
    }

    public function test_self_pay_or_no_list_in_force_gives_no_warning(): void
    {
        DB::table('visits')->where('id', $this->visit->id)->update(['coverage_type' => 'self_pay', 'panel_id' => null, 'coverage_panel_name_snapshot' => null]);
        $this->assertSame([], app(PanelMedicineWarnings::class)->check($this->visit->refresh(), $this->lines(), true));

        DB::table('visits')->where('id', $this->visit->id)->update(['coverage_type' => 'panel', 'panel_id' => $this->panel->id, 'coverage_panel_name_snapshot' => $this->panel->name, 'registered_at' => '2019-06-01 02:00:00']);
        $this->assertSame([], app(PanelMedicineWarnings::class)->check($this->visit->refresh(), $this->lines(), true), 'No list was in force on the visit date.');
    }

    public function test_the_doctor_checks_the_plan_on_screen_without_amounts_and_nothing_is_saved(): void
    {
        $before = DB::table('audit_logs')->count();
        $this->actingAs($this->doctor)->withSession(['active_branch_id' => $this->branch->id])
            ->postJson(route('encounters.treatment-plan.panel-medicine-warnings', $this->visit), ['expected_branch_id' => $this->branch->id, 'lines' => [
                ['key' => 'new-1', 'medicine' => $this->medicines['para']->public_id, 'quantity' => '30'],
                ['key' => 'new-2', 'medicine' => (string) Str::uuid(), 'quantity' => '1'],
            ]])->assertOk()
            ->assertJsonPath('data.0.rule', 'quantity')->assertJsonPath('data.1.rule', 'price')
            ->assertJsonPath('data.1.text', 'Synthetic Care: Synthetic Paracetamol\'s price is above Synthetic Care\'s price limit.')
            ->assertJsonCount(3, 'data');
        $this->assertSame($before, DB::table('audit_logs')->count());

        // Another doctor's patient is not found, and someone without the plan permission is refused.
        $this->actingAs($this->actor('resident_doctor'))->withSession(['active_branch_id' => $this->branch->id])
            ->postJson(route('encounters.treatment-plan.panel-medicine-warnings', $this->visit), ['expected_branch_id' => $this->branch->id, 'lines' => []])->assertNotFound();
        $this->actingAs($this->actor('finance_officer'))
            ->postJson(route('encounters.treatment-plan.panel-medicine-warnings', $this->visit), ['expected_branch_id' => $this->branch->id, 'lines' => []])->assertForbidden();
    }

    public function test_the_draft_bill_carries_the_warnings_key(): void
    {
        [, $ca, $visit] = $this->billingFixture();
        $invoice = app(BillingBuilderService::class)->build($ca, $visit, ['expected_branch_id' => $visit->branch_id, 'lock_version' => null]);
        $this->assertSame('draft', $invoice->status);
        $this->actingAs($ca)->get(route('billing.show', $visit))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('billing.panelMedicineWarnings', []));
    }
}
