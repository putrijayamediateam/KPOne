<?php

namespace Tests\Feature\Billing;

use App\Domain\Visit\Billing\Services\PanelClaimService;
use App\Domain\Visit\Billing\Services\ResponsibilityService;
use App\Domain\Visit\Models\Panel;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

/**
 * Clean Look Stage 3: the Panel invoices page carries the sums for the whole result as integer sen, so the summary
 * strip and the Total row add the same figures the rows show. Hand-checked example: one finalised 100.00 invoice with
 * an approved Panel share of 30.00 and no adjustment gives 10000, 3000 and 0 sen.
 */
class PanelInvoiceTotalsTest extends BillingTestCase
{
    public function test_totals_are_integer_sen_sums_of_the_rows_and_zero_before_a_panel_is_chosen(): void
    {
        [, , $visit, $invoice] = $this->finalizedFixture(10000);
        $finance = $this->actor('finance_officer');
        $officer = $this->actor('panel_officer');
        $panel = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'name' => 'Synthetic Panel Totals']);
        DB::table('billing_approval_limits')->insert(['organisation_id' => $this->organisation->id, 'branch_id' => $this->branch->id, 'user_id' => $officer->id, 'capability' => 'panel', 'limit_sen' => 3000]);
        $service = app(ResponsibilityService::class);
        $this->selectBranch($finance);
        $proposal = $service->propose($finance, $visit, $invoice->refresh(), 'panel', ['expected_branch_id' => $this->branch->id, 'lock_version' => $invoice->lock_version, 'amount_sen' => 3000, 'panel_id' => $panel->id, 'reason' => 'Synthetic panel']);
        $this->selectBranch($officer);
        $service->approve($officer, $visit, $invoice->refresh(), 'panel', $proposal->public_id, ['expected_branch_id' => $this->branch->id, 'lock_version' => $invoice->lock_version, 'proposal_lock_version' => $proposal->lock_version]);
        app(PanelClaimService::class)->prepare($officer, $proposal->refresh(), ['expected_branch_id' => $this->branch->id]);
        $this->selectBranch($officer, $this->branch);

        // Nothing chosen yet: the shape is stable and every total is zero.
        $this->get(route('panel-invoices.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('ready', false)->where('totals.invoiceTotalSen', 0)->where('totals.panelAmountSen', 0)->where('totals.panelAdjustmentSen', 0));

        // One Panel invoice: 100.00 invoice, 30.00 Panel share, no adjustment.
        $this->get(route('panel-invoices.index', ['panel' => 'Synthetic Panel Totals']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('ready', true)->where('total', 1)
            ->where('totals.invoiceTotalSen', 10000)->where('totals.panelAmountSen', 3000)->where('totals.panelAdjustmentSen', 0)
            ->where('rows.0.invoiceTotalSen', 10000)->where('rows.0.panelAmountSen', 3000));

        // Another Panel name matches nothing, so its totals are zero rather than carried over.
        $this->get(route('panel-invoices.index', ['panel' => 'Some Other Panel']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 0)->where('totals.invoiceTotalSen', 0)->where('totals.panelAmountSen', 0));
    }

    public function test_your_downloads_lists_only_the_persons_own_exports_with_filters_and_row_count(): void
    {
        [, , $visit, $invoice] = $this->finalizedFixture(10000);
        $finance = $this->actor('finance_officer');
        $officer = $this->actor('panel_officer');
        $other = $this->actor('panel_officer');
        $panel = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'name' => 'Synthetic Panel Downloads']);
        DB::table('billing_approval_limits')->insert(['organisation_id' => $this->organisation->id, 'branch_id' => $this->branch->id, 'user_id' => $officer->id, 'capability' => 'panel', 'limit_sen' => 3000]);
        $service = app(ResponsibilityService::class);
        $this->selectBranch($finance);
        $proposal = $service->propose($finance, $visit, $invoice->refresh(), 'panel', ['expected_branch_id' => $this->branch->id, 'lock_version' => $invoice->lock_version, 'amount_sen' => 3000, 'panel_id' => $panel->id, 'reason' => 'Synthetic panel']);
        $this->selectBranch($officer);
        $service->approve($officer, $visit, $invoice->refresh(), 'panel', $proposal->public_id, ['expected_branch_id' => $this->branch->id, 'lock_version' => $invoice->lock_version, 'proposal_lock_version' => $proposal->lock_version]);
        app(PanelClaimService::class)->prepare($officer, $proposal->refresh(), ['expected_branch_id' => $this->branch->id]);

        // No download yet: the list is empty.
        $this->selectBranch($officer, $this->branch);
        $this->get(route('panel-invoices.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('downloads', []));

        // One download by this officer: one row, with the Panel, the dates and the row count (1), and no invoice data.
        $params = ['panel' => 'Synthetic Panel Downloads'];
        $this->get(route('panel-invoices.download', $params))->assertOk();
        $this->get(route('panel-invoices.index', $params))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('downloads', 1)
            ->where('downloads.0.panel', 'Synthetic Panel Downloads')
            ->where('downloads.0.rowCount', 1)
            ->has('downloads.0.at')
            ->missing('downloads.0.invoiceNumber'));

        // Another officer at the same branch sees none of it.
        $this->selectBranch($other, $this->branch);
        $this->get(route('panel-invoices.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('downloads', []));
    }

    public function test_the_invoice_link_is_given_only_to_someone_who_can_open_the_invoice(): void
    {
        [, , $visit, $invoice] = $this->finalizedFixture(10000);
        $finance = $this->actor('finance_officer');
        $officer = $this->actor('panel_officer');
        $panel = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'name' => 'Synthetic Panel Links']);
        DB::table('billing_approval_limits')->insert(['organisation_id' => $this->organisation->id, 'branch_id' => $this->branch->id, 'user_id' => $officer->id, 'capability' => 'panel', 'limit_sen' => 3000]);
        $service = app(ResponsibilityService::class);
        $this->selectBranch($finance);
        $proposal = $service->propose($finance, $visit, $invoice->refresh(), 'panel', ['expected_branch_id' => $this->branch->id, 'lock_version' => $invoice->lock_version, 'amount_sen' => 3000, 'panel_id' => $panel->id, 'reason' => 'Synthetic panel']);
        $this->selectBranch($officer);
        $service->approve($officer, $visit, $invoice->refresh(), 'panel', $proposal->public_id, ['expected_branch_id' => $this->branch->id, 'lock_version' => $invoice->lock_version, 'proposal_lock_version' => $proposal->lock_version]);
        app(PanelClaimService::class)->prepare($officer, $proposal->refresh(), ['expected_branch_id' => $this->branch->id]);

        // A Panel officer holds billing.summary.branch, so the row carries the link to that visit's billing page.
        $this->assertTrue($officer->can('billing.summary.branch'));
        $this->selectBranch($officer, $this->branch);
        $link = route('billing.show', ['visit' => $visit->visit_number], false);
        $this->get(route('panel-invoices.index', ['panel' => 'Synthetic Panel Links']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.invoiceUrl', $link));
        $this->get($link)->assertOk();

        // Without either billing permission the same person gets no link (the row is plain text on the page).
        foreach (['billing.view.branch', 'billing.summary.branch'] as $permission) {
            DB::table('role_has_permissions')->whereIn('permission_id', DB::table('permissions')->where('name', $permission)->pluck('id'))
                ->whereIn('role_id', DB::table('roles')->where('name', 'panel_officer')->pluck('id'))->delete();
        }
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $this->get(route('panel-invoices.index', ['panel' => 'Synthetic Panel Links']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.invoiceUrl', null));
    }
}
