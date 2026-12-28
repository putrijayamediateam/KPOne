<?php

namespace Tests\Feature\Billing;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Patient\Models\PatientIdentifier;
use App\Domain\Visit\Billing\Models\Invoice;
use App\Domain\Visit\Billing\Models\PanelClaim;
use App\Domain\Visit\Billing\Services\PanelClaimService;
use App\Domain\Visit\Models\Panel;
use App\Domain\Visit\Models\Visit;

/** Billing page 11 (owner, 28 Dec 2026): bills and Panel claims in the Ctrl K search box. */
class BillingSearchTest extends BillingTestCase
{
    use ApprovedPanelAllocations;

    public function test_bills_and_claims_are_found_by_name_ic_invoice_visit_member_ref_and_claim_number(): void
    {
        [$visit, $invoice, $claim] = $this->claimFixture();
        PatientIdentifier::query()->where('patient_id', $visit->patient_id)->firstOrFail()
            ->forceFill(['identifier_type' => 'nric', 'issuing_country_code' => 'MY', 'normalized_value' => '900101145555'])->save();
        $name = $visit->patient->full_name;

        foreach ([mb_strtoupper($name), '900101-14-5555', '900101145555', mb_strtolower($invoice->invoice_number), $visit->visit_number] as $text) {
            $response = $this->postJson(route('billing.search'), ['query' => $text])->assertOk()
                ->assertJsonPath('bills.0.invoiceNumber', $invoice->invoice_number)
                ->assertJsonPath('bills.0.status', 'Awaiting billing')
                ->assertJsonPath('bills.0.href', route('billing.show', $visit, false))
                ->assertJsonPath('claims.0.claimNo', (string) $claim->id)
                ->assertJsonPath('claims.0.status', 'Prepared')
                ->assertJsonPath('claims.0.href', route('panel-claims.show', $claim, false));
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertStringNotContainsString('5555', $response->getContent());
        }
        $this->postJson(route('billing.search'), ['query' => 'synthetic-test-ref'])->assertOk()->assertJsonCount(1, 'claims');
        foreach ([(string) $claim->id, 'PCL-'.str_pad((string) $claim->id, 8, '0', STR_PAD_LEFT)] as $number) {
            $this->postJson(route('billing.search'), ['query' => $number])->assertOk()->assertJsonPath('claims.0.claimNo', (string) $claim->id);
        }
        // Wildcards are plain text and a 1 or 2 letter search is refused.
        $this->postJson(route('billing.search'), ['query' => '%%%'])->assertOk()->assertJsonCount(0, 'bills')->assertJsonCount(0, 'claims');
        $this->postJson(route('billing.search'), ['query' => 'ab'])->assertUnprocessable();
    }

    public function test_each_half_needs_its_own_permission_and_only_the_active_branch_is_searched(): void
    {
        [$visit, $invoice] = $this->claimFixture();

        // A CA opens bills but not Panel claims.
        $ca = $this->actor('ca');
        $this->selectBranch($ca, $visit->branch);
        $this->postJson(route('billing.search'), ['query' => $invoice->invoice_number])->assertOk()->assertJsonCount(1, 'bills')->assertJsonCount(0, 'claims');

        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($doctor, $visit->branch);
        $this->postJson(route('billing.search'), ['query' => $invoice->invoice_number])->assertForbidden();

        $other = Branch::query()->where('organisation_id', $visit->organisation_id)->where('id', '<>', $visit->branch_id)->firstOrFail();
        $director = $this->actor('director', $other);
        $this->selectBranch($director, $other);
        $this->postJson(route('billing.search'), ['query' => $invoice->invoice_number])->assertOk()->assertJsonCount(0, 'bills')->assertJsonCount(0, 'claims');
    }

    /** @return array{0: Visit, 1: Invoice, 2: PanelClaim} */
    private function claimFixture(): array
    {
        [$allocation, $invoice] = $this->approvedAllocation(Panel::factory()->create(['organisation_id' => $this->organisation->id, 'code' => 'SYNTH-FIND']));
        $visit = Visit::query()->with(['patient', 'branch'])->findOrFail($invoice->visit_id);
        $this->selectBranch($this->officer(), $visit->branch);
        $claim = app(PanelClaimService::class)->prepare($this->officer(), $allocation, ['expected_branch_id' => $visit->branch_id]);

        return [$visit, $invoice, $claim];
    }
}
