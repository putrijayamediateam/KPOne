<?php

namespace Tests\Feature\Reports;

use App\Domain\Visit\Billing\Services\PanelClaimService;
use App\Domain\Visit\Billing\Services\ResponsibilityService;
use App\Domain\Visit\Models\Panel;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Clean Look Stage 3: the Daily summary returns the breakdowns behind its Panel and Due columns ("Panel by Panel" and
 * "Due by week"). They are built from the same figures as the columns, so each breakdown adds up to its total.
 * Hand-checked example: one 100.00 invoice with an approved Panel share of 30.00 and an approved pay-later of 20.00.
 */
class DailySummaryBreakdownTest extends BillingTestCase
{
    public function test_the_breakdowns_add_up_to_the_panel_and_due_totals(): void
    {
        [, , $visit, $invoice] = $this->finalizedFixture(10000);
        $finance = $this->actor('finance_officer');
        $officer = $this->actor('panel_officer');
        $panel = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'name' => 'Synthetic Panel Breakdown']);
        $service = app(ResponsibilityService::class);
        foreach (['panel' => [$officer, 3000], 'deferment' => [$finance, 2000]] as $capability => [$approver, $amount]) {
            DB::table('billing_approval_limits')->insert(['organisation_id' => $this->organisation->id, 'branch_id' => $this->branch->id, 'user_id' => $approver->id, 'capability' => $capability, 'limit_sen' => $amount]);
            $this->selectBranch($finance);
            $proposal = $service->propose($finance, $visit, $invoice->refresh(), $capability, ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version, 'amount_sen' => $amount, 'panel_id' => $panel->id, 'due_date' => '2027-01-05', 'reason' => 'Synthetic responsibility']);
            $this->selectBranch($approver);
            $service->approve($approver, $visit, $invoice->refresh(), $capability, $proposal->public_id, ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version, 'proposal_lock_version' => $proposal->lock_version]);
            if ($capability === 'panel') {
                app(PanelClaimService::class)->prepare($officer, $proposal->refresh(), ['expected_branch_id' => $visit->branch_id]);
            }
        }
        $this->selectBranch($finance);
        $date = now()->setTimezone($this->branch->timezone)->toDateString();
        $result = $this->postJson(route('reports.daily-summary.run'), ['expected_branch_id' => $this->branch->id, 'from' => $date, 'to' => $date])->assertOk()->json('result');

        // Panel by Panel: one Panel, one invoice, 30.00; and it equals the Panel total.
        $this->assertSame([['name' => 'Synthetic Panel Breakdown', 'invoices' => 1, 'amount' => '30.00']], $result['breakdowns']['panel']);
        $this->assertSame('30.00', $result['totals']['Panel approved (invoice finalisation date, MYR)']);

        // Due by week: one week with one bill of 20.00; and it equals the Due total. A one-day week is labelled with that single date.
        $label = now()->setTimezone($this->branch->timezone)->format('j M');
        $this->assertSame([['label' => $label, 'bills' => 1, 'amount' => '20.00']], $result['breakdowns']['due']);
        $this->assertSame('20.00', $result['totals']['Due approved pay-later outstanding (invoice finalisation date, MYR)']);

        // An empty period has empty breakdowns, not missing ones.
        $empty = $this->postJson(route('reports.daily-summary.run'), ['expected_branch_id' => $this->branch->id, 'from' => '2020-01-01', 'to' => '2020-01-02'])->assertOk()->json('result');
        $this->assertSame(['panel' => [], 'due' => []], $empty['breakdowns']);

        // The other reports carry an empty breakdowns list, so the page can rely on the key.
        $this->assertSame([], $this->postJson(route('reports.panel-summary.run'), ['expected_branch_id' => $this->branch->id, 'from' => $date, 'to' => $date])->assertOk()->json('result.breakdowns'));
    }
}
