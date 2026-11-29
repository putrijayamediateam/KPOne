<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomePanel;
use App\Domain\Visit\Billing\Services\PanelClaimService;
use App\Domain\Visit\Billing\Services\ResponsibilityService;
use App\Domain\Visit\Models\Panel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\BillingTestCase;
use Tests\Support\OtcDispensaryFixtures;
use Tests\Support\ReportEvidence;

/**
 * Role homes: the Panel Officer's My day reads the Panel Claims lists' counts and the Panel summary report's own totals for the active
 * branch, behind each page's permission, and the price changes waiting. Synthetic data only.
 */
final class RoleHomePanelTest extends BillingTestCase
{
    use OtcDispensaryFixtures, ReportEvidence;

    public function test_the_panel_home_reads_the_summary_totals_and_the_claim_counts_and_leaves_out_what_a_role_may_not_open(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-01 10:00:00', 'Asia/Kuala_Lumpur'));
        $first = $this->finalizedFixture(10000);
        $officer = $this->actor('panel_officer');
        $finance = $this->actor('finance_officer');
        $panel = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'name' => 'Synthetic Panel']);
        DB::table('billing_approval_limits')->insert(['organisation_id' => $this->organisation->id, 'branch_id' => $this->branch->id, 'user_id' => $officer->id, 'capability' => 'panel', 'limit_sen' => 10000]);
        $svc = app(ResponsibilityService::class);
        $claims = app(PanelClaimService::class);
        // 0: submitted and undecided (3000); 1: prepared, never submitted (1000).
        foreach ([3000, 1000] as $i => $amount) {
            [, , $visit, $invoice] = $i === 0 ? $first : $this->anotherReportInvoice();
            $this->selectBranch($finance);
            $proposal = $svc->propose($finance, $visit, $invoice, 'panel', ['expected_branch_id' => $this->branch->id, 'lock_version' => $invoice->lock_version, 'amount_sen' => $amount, 'panel_id' => $panel->id, 'reason' => 'Synthetic responsibility']);
            $this->selectBranch($officer);
            $svc->approve($officer, $visit, $invoice->refresh(), 'panel', $proposal->public_id, ['expected_branch_id' => $this->branch->id, 'lock_version' => $invoice->lock_version, 'proposal_lock_version' => $proposal->lock_version]);
            $claim = $claims->prepare($officer, $proposal->refresh(), ['expected_branch_id' => $this->branch->id]);
            if ($i === 0) {
                $claims->submit($officer, $claim, ['expected_branch_id' => $this->branch->id, 'lock_version' => $claim->lock_version]);
            }
        }

        $this->selectBranch($officer);
        $home = app(RoleHomePanel::class)->for($officer);
        $rows = collect($home['figures']['rows'])->keyBy('key');
        $this->assertSame('RM 30.00', $rows['awaiting']['text'], 'the submitted claim waits for a decision');
        $this->assertSame('RM 10.00', $rows['unclaimed']['text'], 'the prepared claim is not claimed yet');
        $this->assertSame('RM 0.00', $rows['outstanding']['text']);
        $this->assertNull($rows['awaiting']['over90']);
        $this->assertSame('/reports/panel-summary', $home['figures']['href']);
        $this->assertArrayHasKey('toClaim', $home['work']);
        $this->assertSame('/panel-price-changes', $home['priceChanges']['href']);
        $this->assertSame(0, $home['priceChanges']['count']);
        $this->assertStringNotContainsString('Synthetic Panel', json_encode($home), 'no Panel name leaves');

        // The first load carries the same block.
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('panelHome.figures.rows.0.key', 'awaiting')->has('panelHome.work.toClaim.count'));

        // A role with none of these pages gets no block.
        $this->selectBranch($marketing = $this->actor('marketing'));
        $this->assertNull(app(RoleHomePanel::class)->for($marketing));
    }
}
