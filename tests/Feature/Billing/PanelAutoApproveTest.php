<?php

namespace Tests\Feature\Billing;

use App\Domain\Visit\Billing\Services\ResponsibilityService;
use App\Domain\Visit\Models\Panel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Billing page 5 (owner, 24 Dec 2026, card A): the Panel share proposed when the CA confirms the bill after dispensing
 * is approved by the system at once, with no approval limit, so the visit can complete at the counter.
 */
class PanelAutoApproveTest extends BillingTestCase
{
    public function test_the_proposers_own_panel_share_is_approved_automatically_without_a_limit_and_logged(): void
    {
        config(['panel-claims.auto_create' => true]);
        [, $ca, $visit, $invoice] = $this->finalizedFixture();
        $panel = Panel::factory()->create(['organisation_id' => $visit->organisation_id]);
        $service = app(ResponsibilityService::class);
        $proposal = $service->propose($ca, $visit, $invoice, 'panel', ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version, 'amount_sen' => '3000', 'panel_id' => $panel->id, 'reason' => 'Panel share from dispensing.']);
        $this->assertDatabaseMissing('billing_approval_limits', ['user_id' => $ca->id]);

        $service->approveAutomatically($ca, $visit, $invoice->refresh(), $proposal->public_id);

        $this->assertDatabaseHas('coverage_allocations', ['id' => $proposal->id, 'status' => 'approved', 'approved_by_user_id' => $ca->id, 'approved_automatically' => true]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'billing.responsibility_auto_approved']);
        // The claim is prepared for the Panel Officer to check before sending (PNL-28a).
        $this->assertDatabaseHas('panel_claims', ['coverage_allocation_id' => $proposal->id]);
        $this->selectBranch($ca);
        $this->get(route('billing.show', $visit))->assertInertia(fn (Assert $p) => $p->where('billing.invoice.state.panel', 3000)->where('billing.invoice.state.due_now', 1000));
    }

    public function test_only_the_proposer_and_only_a_current_proposal(): void
    {
        [, $ca, $visit, $invoice] = $this->finalizedFixture();
        $panel = Panel::factory()->create(['organisation_id' => $visit->organisation_id]);
        $service = app(ResponsibilityService::class);
        $proposal = $service->propose($ca, $visit, $invoice, 'panel', ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version, 'amount_sen' => '3000', 'panel_id' => $panel->id, 'reason' => 'Synthetic']);
        $other = $this->actor('ca');

        try {
            $service->approveAutomatically($other, $visit, $invoice->refresh(), $proposal->public_id);
            $this->fail('Another person may not approve automatically.');
        } catch (ValidationException) {
        }
        $this->assertSame('proposed', DB::table('coverage_allocations')->where('id', $proposal->id)->value('status'));

        $service->approveAutomatically($ca, $visit, $invoice->refresh(), $proposal->public_id);
        $this->expectException(ValidationException::class);
        $service->approveAutomatically($ca, $visit, $invoice->refresh(), $proposal->public_id);
    }
}
