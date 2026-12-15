<?php

namespace Tests\Feature\Billing;

use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\CoverageAllocation;
use App\Domain\Visit\Billing\Models\Invoice;
use App\Domain\Visit\Billing\Models\PanelClaim;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineListService;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineMatch;
use App\Domain\Visit\Billing\Services\ResponsibilityService;
use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * PNL-MED-4 (owner, 15 Dec 2026): the Panel's own code beside each medicine line on the claim page, from the Panel's
 * list in force on the visit date through the PNL-MED-2 match. Read only; nothing is stored on the claim.
 */
class PanelClaimMedicineCodesTest extends BillingTestCase
{
    public function test_a_matched_medicine_line_shows_the_panels_code_and_other_lines_show_none(): void
    {
        [$officer, $claim, $panel] = $this->claimWithMedicineLine('SYN-PARA');
        $this->approvedList($panel, '2020-01-01');

        $this->get(route('panel-claims.show', $claim))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('claim.lines', 3)
            ->where('claim.lines.0.type', 'consultation')->where('claim.lines.0.panelCode', null)
            ->where('claim.lines.1.type', 'medicine')->where('claim.lines.1.panelCode', 'SYN-001')
            // A medicine line whose code names no catalogue medicine gets no Panel code.
            ->where('claim.lines.2.panelCode', null));
        $this->assertSame(0, DB::table('audit_logs')->where('actor_user_id', $officer->id)->where('event', 'like', '%panel_code%')->count());
    }

    public function test_no_code_without_a_list_in_force_on_the_visit_date(): void
    {
        [, $claim, $panel] = $this->claimWithMedicineLine('SYN-PARA');
        $this->approvedList($panel, now()->addMonths(2)->startOfMonth()->toDateString());
        $this->get(route('panel-claims.show', $claim))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('claim.lines.1.panelCode', null));

    }

    /**
     * A finalized Panel invoice with its claim, then synthetic medicine lines 2 (our charge code) and 3 (an unknown code) on the claim
     * (the billing fixture bills a consultation only).
     *
     * @return array{0: User, 1: PanelClaim, 2: Panel}
     */
    private function claimWithMedicineLine(string $chargeCode): array
    {
        [$officer, , $invoice, $allocation, $panel] = $this->approvedPanelFixture();
        $this->post(route('panel-claims.store', $allocation), $this->creationPayload($allocation, $invoice))->assertRedirect();
        $claim = PanelClaim::query()->where('invoice_id', $invoice->id)->sole();

        $medicine = MedicineCatalogueItem::factory()->create(['organisation_id' => $invoice->organisation_id, 'display_name' => 'Synthetic Paracetamol', 'is_active' => true]);
        $charge = new ChargeDefinition;
        $charge->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $invoice->organisation_id, 'code' => $chargeCode.'-'.$medicine->id, 'type' => 'medicine', 'display_name' => $medicine->display_name,
            'unit' => 'tablet', 'source_key' => 'medicine:'.$medicine->id, 'medicine_catalogue_item_id' => $medicine->id])->save();
        $code = $chargeCode.'-'.$medicine->id;
        DB::table('panel_claim_lines')->insert(['organisation_id' => $claim->organisation_id, 'branch_id' => $claim->branch_id, 'panel_claim_id' => $claim->id, 'line_number' => 2,
            'line_type' => 'medicine', 'display_name' => $medicine->display_name, 'code_snapshot' => $code, 'unit_snapshot' => 'tablet',
            'quantity' => 10, 'unit_price_sen' => 0, 'line_total_sen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('panel_claim_lines')->insert(['organisation_id' => $claim->organisation_id, 'branch_id' => $claim->branch_id, 'panel_claim_id' => $claim->id, 'line_number' => 3,
            'line_type' => 'medicine', 'display_name' => 'Synthetic unknown medicine', 'code_snapshot' => 'SYN-NO-SUCH-CODE', 'unit_snapshot' => 'tablet',
            'quantity' => 1, 'unit_price_sen' => 0, 'line_total_sen' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $match = new PanelMedicineMatch;
        $match->forceFill(['organisation_id' => $invoice->organisation_id, 'panel_id' => $panel->id, 'match_key' => PanelMedicineMatch::keyFor('SYN-001', 'x', null),
            'panel_name' => 'SYN-001', 'kind' => 'medicine', 'medicine_catalogue_item_id' => $medicine->id, 'matched_by_user_id' => $officer->id, 'lock_version' => 1])->save();
        $this->selectBranch($officer, $this->branch);

        return [$officer, $claim, $panel];
    }

    private function approvedList(Panel $panel, string $effectiveFrom): void
    {
        $officer = $this->actor('panel_officer');
        $finance = $this->actor('finance_officer');
        $this->selectBranch($officer, $this->branch);
        $this->selectBranch($finance, $this->branch);
        $service = app(PanelMedicineListService::class);
        $list = $service->create($officer, ['expected_branch_id' => $this->branch->id, 'panel' => $panel->id, 'month' => '2026-12', 'idempotency_key' => (string) Str::uuid()]);
        $service->upload($officer, $list, ['expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version, 'sheet' => 'micare_hmo_max_qty'],
            UploadedFile::fake()->createWithContent('micare.csv', "MiCare ID,Medicine name,Unit price (RM),Unit,Max qty,Max value (RM)\nSYN-001,Synthetic Paracetamol,0.15,TAB,20,2.00\n"));
        $service->submit($officer, $list, ['expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version]);
        $service->approve($finance, $list, ['expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version, 'effective_from' => $effectiveFrom]);
        $this->actingAs($officer);
        $this->selectBranch($officer, $this->branch);
    }

    /** @return array{0: User, 1: mixed, 2: Invoice, 3: CoverageAllocation, 4: Panel} */
    private function approvedPanelFixture(): array
    {
        [, $ca, $visit, $invoice] = $this->finalizedFixture();
        $panel = Panel::factory()->create(['organisation_id' => $visit->organisation_id]);
        $this->selectBranch($ca, $this->branch);
        $allocation = app(ResponsibilityService::class)->propose($ca, $visit, $invoice, 'panel', [
            'expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version, 'amount_sen' => 3000,
            'reason' => 'Synthetic Panel responsibility for tests', 'panel_id' => $panel->id, 'member_reference' => 'SYNTHETIC-TEST-REF',
        ]);
        $panelOfficer = $this->actor('panel_officer');
        DB::table('billing_approval_limits')->insert(['organisation_id' => $visit->organisation_id, 'branch_id' => $visit->branch_id, 'user_id' => $panelOfficer->id, 'capability' => 'panel', 'limit_sen' => 4000]);
        $this->selectBranch($panelOfficer, $this->branch);
        app(ResponsibilityService::class)->approve($panelOfficer, $visit, $invoice, 'panel', $allocation->public_id, [
            'expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->refresh()->lock_version, 'proposal_lock_version' => $allocation->lock_version,
        ]);
        $this->actingAs($panelOfficer);

        return [$panelOfficer, $visit, Invoice::query()->whereKey($invoice->id)->firstOrFail(), CoverageAllocation::query()->findOrFail($allocation->id), $panel];
    }

    /** @return array<string, mixed> */
    private function creationPayload(CoverageAllocation $allocation, Invoice $invoice): array
    {
        return [
            'expected_branch_id' => $allocation->branch_id, 'allocation_lock_version' => $allocation->lock_version, 'invoice_lock_version' => $invoice->lock_version,
            'idempotency_key' => (string) Str::uuid(), 'submitted_date' => now()->setTimezone($this->branch->timezone)->toDateString(), 'remarks' => 'Synthetic claim remarks',
        ];
    }
}
