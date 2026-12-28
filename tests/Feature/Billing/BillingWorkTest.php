<?php

namespace Tests\Feature\Billing;

use App\Domain\Access\BillingPermissions;
use App\Domain\Access\PermissionCatalogue;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\Organisation;
use App\Domain\Visit\Billing\Services\ResponsibilityService;
use App\Domain\Visit\Models\Panel;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

class BillingWorkTest extends BillingTestCase
{
    public function test_panel_navigation_lists_only_current_responsibility_and_reuses_secured_review(): void
    {
        [, $ca, $visit, $invoice] = $this->finalizedFixture();
        $panelActor = $this->actor('panel_officer');
        $this->selectBranch($panelActor);
        $this->get(route('clinic.panel-responsibility'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('work.data', 0));
        $this->get(route('panel-claims.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('PanelClaims/Index')->has('work.eligible.data', 0)->has('work.claims.data', 0));
        $this->selectBranch($ca);
        app(ResponsibilityService::class)->propose($ca, $visit, $invoice, 'deferment', ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version, 'amount_sen' => 1000, 'due_date' => now()->addDay()->toDateString(), 'reason' => 'Synthetic private reason']);
        $panel = Panel::factory()->create(['organisation_id' => $visit->organisation_id]);
        app(ResponsibilityService::class)->propose($ca, $visit, $invoice->refresh(), 'panel', ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version, 'amount_sen' => 3000, 'reason' => 'Synthetic coverage', 'panel_id' => $panel->id, 'member_reference' => 'SYNTHETIC-PRIVATE']);
        $this->selectBranch($panelActor);
        $this->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('workspace.navigation.panelWork', true)->where('workspace.navigation.financeWork', false)->where('workspace.navigation.registration', false));
        $response = $this->get(route('clinic.panel-responsibility'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('FinancialWork/Index')->has('work.data', 1)
            ->where('work.data.0.amountSen', 3000)->where('work.data.0.status', 'proposed')->where('work.data.0.reviewUrl', route('billing.show', $visit))
            ->missing('work.data.0.state')->missing('work.data.0.reason')->missing('work.data.0.dueDate')->missing('work.data.0.lines'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertDontSee('Synthetic private reason')->assertDontSee('SYNTHETIC-PRIVATE');
        $this->get(route('billing.show', $visit))->assertOk()->assertInertia(fn (Assert $p) => $p->has('billing.invoice.lines', 1)->where('billing.deferment', null)->where('billing.can.pay', false)->where('billing.can.complete', false));
        $this->post(route('billing.payment', [$visit, $invoice]), [])->assertForbidden();
        $this->post(route('billing.complete', $visit), [])->assertForbidden();
        $this->get(route('billing.work'))->assertForbidden();
    }

    public function test_panel_responsibility_shows_only_the_actors_own_branch_limit_read_only(): void
    {
        [, $ca, $visit, $invoice] = $this->finalizedFixture();
        $panelActor = $this->actor('panel_officer');
        $other = $this->actor('panel_officer');
        $panel = Panel::factory()->create(['organisation_id' => $visit->organisation_id]);
        $this->selectBranch($ca);
        app(ResponsibilityService::class)->propose($ca, $visit, $invoice, 'panel', ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version, 'amount_sen' => 3000, 'reason' => 'Synthetic coverage', 'panel_id' => $panel->id, 'member_reference' => 'SYNTHETIC-1']);

        // No limit set: the prop is null and no row is over a limit.
        $this->selectBranch($panelActor);
        $this->get(route('clinic.panel-responsibility'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('work.approvalLimitSen', null)->where('work.data.0.overLimit', false));

        // A limit for this actor at this branch, a limit for the same actor at another branch and a limit for another user: only the first shows.
        $otherBranch = Branch::query()->where('organisation_id', $visit->organisation_id)->where('id', '<>', $visit->branch_id)->firstOrFail();
        DB::table('billing_approval_limits')->insert([
            ['organisation_id' => $visit->organisation_id, 'branch_id' => $visit->branch_id, 'user_id' => $panelActor->id, 'capability' => 'panel', 'limit_sen' => 2000],
            ['organisation_id' => $visit->organisation_id, 'branch_id' => $otherBranch->id, 'user_id' => $panelActor->id, 'capability' => 'panel', 'limit_sen' => 9999],
            ['organisation_id' => $visit->organisation_id, 'branch_id' => $visit->branch_id, 'user_id' => $other->id, 'capability' => 'panel', 'limit_sen' => 8888],
            ['organisation_id' => $visit->organisation_id, 'branch_id' => $visit->branch_id, 'user_id' => $panelActor->id, 'capability' => 'deferment', 'limit_sen' => 7777],
        ]);
        $this->get(route('clinic.panel-responsibility'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('work.approvalLimitSen', 2000)->where('work.data.0.amountSen', 3000)->where('work.data.0.overLimit', true));

        // Reading the page changes nothing: the limits stay as they were.
        $this->assertSame(4, DB::table('billing_approval_limits')->count());
        $this->assertSame(2000, (int) DB::table('billing_approval_limits')->where('user_id', $panelActor->id)->where('branch_id', $visit->branch_id)->where('capability', 'panel')->value('limit_sen'));

        // Same permission gate as before: clinic roles stay forbidden, and the Finance page carries no limit prop.
        $this->selectBranch($ca, $visit->branch);
        $this->get(route('clinic.panel-responsibility'))->assertForbidden();
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);
        $this->get(route('billing.work'))->assertOk()->assertInertia(fn (Assert $p) => $p->missing('work.approvalLimitSen')->missing('work.data.0.overLimit'));
    }

    public function test_panel_responsibility_approves_a_share_within_the_readers_limit_from_the_list(): void
    {
        [, $ca, $visit, $invoice] = $this->finalizedFixture();
        $panelActor = $this->actor('panel_officer');
        $panel = Panel::factory()->create(['organisation_id' => $visit->organisation_id, 'name' => 'Synthetic Panel']);
        $this->selectBranch($ca);
        app(ResponsibilityService::class)->propose($ca, $visit, $invoice, 'panel', ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version, 'amount_sen' => 3000, 'reason' => 'Synthetic coverage', 'panel_id' => $panel->id, 'member_reference' => 'SYNTHETIC-1']);
        $this->selectBranch($panelActor);

        // No limit: Review only, with the Panel's name, the invoice total and who proposed it.
        $this->get(route('clinic.panel-responsibility'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('work.data.0.panelName', 'Synthetic Panel')->where('work.data.0.totalSen', $invoice->refresh()->total_sen)
            ->where('work.data.0.proposedBy', fn ($v) => str_starts_with((string) $v, $ca->name))->where('work.data.0.approve', null));

        DB::table('billing_approval_limits')->insert(['organisation_id' => $visit->organisation_id, 'branch_id' => $visit->branch_id, 'user_id' => $panelActor->id, 'capability' => 'panel', 'limit_sen' => 5000]);
        $approve = null;
        $this->get(route('clinic.panel-responsibility'))->assertOk()->assertInertia(function (Assert $p) use (&$approve) {
            $p->has('work.data.0.approve.url');
            $approve = $p->toArray()['props']['work']['data'][0]['approve'];
        });
        $this->post($approve['url'], ['expected_branch_id' => $approve['branchId'], 'lock_version' => $approve['lockVersion'],
            'proposal_lock_version' => $approve['proposalLockVersion'], 'return_to' => 'panel-responsibility'])
            ->assertRedirect(route('clinic.panel-responsibility'));
        $this->assertSame('approved', DB::table('coverage_allocations')->where('invoice_id', $invoice->id)->value('status'));
        // Idea 1: the approved share leaves Waiting and shows under Approved.
        $this->get(route('clinic.panel-responsibility'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('work.view', 'waiting')->has('work.data', 0)->where('work.counts', ['waiting' => 0, 'approved' => 1]));
        $this->get(route('clinic.panel-responsibility', ['view' => 'approved']))->assertOk()->assertInertia(fn (Assert $p) => $p->where('work.data.0.status', 'approved')->where('work.data.0.approve', null));
    }

    public function test_finance_navigation_has_financial_summary_only_and_no_new_operational_authority(): void
    {
        [, , $visit, $invoice] = $this->finalizedFixture();
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);
        $this->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('workspace.navigation.financeWork', true)->where('workspace.navigation.registration', false)->where('workspace.navigation.consultation', false));
        $this->get(route('billing.work'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('FinancialWork/Index')->has('work.data', 1)->where('work.data.0.state.total', 4000)->where('work.data.0.state.due_now', 4000)->where('work.data.0.reviewUrl', route('billing.show', $visit))->missing('work.data.0.lines')->missing('work.data.0.payments')->missing('work.data.0.reason'));
        $this->get(route('billing.show', $visit))->assertOk()->assertInertia(fn (Assert $p) => $p->has('billing.invoice.lines', 1)->where('billing.can.complete', false));
        foreach (['visits.complete.branch', 'encounters.view.own', 'dispensary.complete.branch'] as $permission) {
            $this->assertFalse($finance->can($permission));
        }
        $this->post(route('billing.complete', $visit), [])->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'lock_version' => $invoice->lock_version]);
    }

    public function test_clinic_roles_have_no_financial_workspace_navigation_or_direct_access_while_supervisor_approval_remains_narrow(): void
    {
        [$doctor, $ca, $visit, $invoice] = $this->finalizedFixture();
        $supervisor = $this->actor('ca_supervisor');

        foreach ([$ca, $doctor, $supervisor] as $actor) {
            $this->selectBranch($actor, $visit->branch);
            $this->assertFalse($actor->can('panel.work.view.branch'));
            $this->assertFalse($actor->can('finance.work.view.branch'));
            $this->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('workspace.navigation.panelWork', false)
                ->where('workspace.navigation.financeWork', false)
                ->missing('work'));
            $this->get(route('clinic.panel-responsibility'))->assertForbidden();
            $this->get(route('panel-claims.index'))->assertForbidden();
            $this->get(route('billing.work'))->assertForbidden();
        }

        $this->selectBranch($ca, $visit->branch);
        $proposal = app(ResponsibilityService::class)->propose($ca, $visit, $invoice, 'deferment', [
            'expected_branch_id' => $visit->branch_id,
            'lock_version' => $invoice->lock_version,
            'amount_sen' => 1000,
            'due_date' => now()->addDay()->toDateString(),
            'reason' => 'Synthetic governed approval',
        ]);
        DB::table('billing_approval_limits')->insert([
            'organisation_id' => $visit->organisation_id,
            'branch_id' => $visit->branch_id,
            'user_id' => $supervisor->id,
            'capability' => 'deferment',
            'limit_sen' => 1000,
        ]);
        $this->selectBranch($supervisor, $visit->branch);
        app(ResponsibilityService::class)->approve($supervisor, $visit, $invoice, 'deferment', $proposal->public_id, [
            'expected_branch_id' => $visit->branch_id,
            'lock_version' => $invoice->refresh()->lock_version,
            'proposal_lock_version' => $proposal->lock_version,
        ]);

        $this->assertSame('approved', $proposal->refresh()->status);
    }

    public function test_dedicated_panel_and_finance_workspaces_do_not_cross_grant_or_include_technical_admin(): void
    {
        $this->finalizedFixture();
        $panel = $this->actor('panel_officer');
        $finance = $this->actor('finance_officer');
        $technical = $this->actor('technical_admin');

        $this->selectBranch($panel);
        $this->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('workspace.navigation.panelWork', true)
            ->where('workspace.navigation.financeWork', false));
        $this->get(route('clinic.panel-responsibility'))->assertOk();
        $this->get(route('panel-claims.index'))->assertOk();
        $this->get(route('billing.work'))->assertForbidden();

        $this->selectBranch($finance);
        $this->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('workspace.navigation.panelWork', false)
            ->where('workspace.navigation.financeWork', true));
        $this->get(route('clinic.panel-responsibility'))->assertForbidden();
        // PCA-1 (owner decision 2026-11-13): Finance Officers handle Panel claims too.
        $this->get(route('panel-claims.index'))->assertOk();
        $this->get(route('billing.work'))->assertOk();

        $this->selectBranch($technical);
        $this->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('workspace.navigation.panelWork', false)
            ->where('workspace.navigation.financeWork', false)
            ->missing('work'));
        $this->get(route('clinic.panel-responsibility'))->assertForbidden();
        $this->get(route('panel-claims.index'))->assertForbidden();
        $this->get(route('billing.work'))->assertForbidden();
    }

    public function test_work_queues_do_not_trust_browser_branch_scope_and_deny_non_financial_actors(): void
    {
        [, $ca, $visit, $invoice] = $this->finalizedFixture();
        $panel = Panel::factory()->create(['organisation_id' => $visit->organisation_id]);
        app(ResponsibilityService::class)->propose($ca, $visit, $invoice, 'panel', ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version, 'amount_sen' => 4000, 'reason' => 'Synthetic coverage', 'panel_id' => $panel->id]);
        $panelActor = $this->actor('panel_officer');
        $this->selectBranch($panelActor);
        $this->get(route('clinic.panel-responsibility'))->assertInertia(fn (Assert $p) => $p->has('work.data', 1));
        foreach (['technical_admin', 'resident_doctor'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->get(route('profile.edit'))->assertInertia(fn (Assert $p) => $p->where('workspace.navigation.panelWork', false)->where('workspace.navigation.financeWork', false));
            $this->get(route('billing.work'))->assertForbidden();
            $this->post(route('billing.complete', $visit), [])->assertForbidden();
            $this->get(route('clinic.panel-responsibility'))->assertForbidden();
            $this->get(route('panel-claims.index'))->assertForbidden();
        }
        $other = Branch::query()->where('organisation_id', $this->organisation->id)->where('id', '<>', $this->branch->id)->firstOrFail();
        $org = new Organisation;
        $org->forceFill(['code' => 'SYN-OTHER', 'name' => 'Synthetic other', 'is_active' => true])->save();
        $foreign = new Branch;
        $foreign->forceFill(['organisation_id' => $org->id, 'code' => 'SYN-OTHER', 'name' => 'Synthetic other', 'timezone' => 'Asia/Kuala_Lumpur', 'is_active' => true])->save();
        foreach ([$other, $foreign] as $branch) {
            foreach (['finance_officer', 'panel_officer'] as $role) {
                $actor = $this->actor($role, $branch);
                $this->selectBranch($actor, $branch);
                $route = $role === 'finance_officer' ? 'billing.work' : 'clinic.panel-responsibility';
                $this->get(route($route, ['branch_id' => $visit->branch_id, 'organisation_id' => $visit->organisation_id, 'scope' => 'organisation']))->assertOk()->assertInertia(fn (Assert $p) => $p->has('work.data', 0));
                $this->get(route('billing.show', $visit))->assertNotFound();
            }
        }
    }

    public function test_invoice_lines_go_to_finance_panel_and_director_only_and_the_grant_is_not_an_operational_authority(): void
    {
        // FIN-01 (owner decision, 2026-10-08): finance officers, panel officers and directors see
        // invoice lines. No other role gains them, and the permission is not people/access authority.
        $holders = collect(BillingPermissions::roles())
            ->filter(fn (array $permissions): bool => in_array('billing.lines.view.branch', $permissions, true))
            ->keys()->sort()->values()->all();
        $this->assertSame(['director', 'finance_officer', 'panel_officer'], $holders);
        $this->assertNotContains('billing.lines.view.branch', PermissionCatalogue::AUTHORITY_OVER_PEOPLE_AND_ACCESS);

        [, , $visit] = $this->finalizedFixture();
        foreach (['panel_officer', 'director'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->get(route('billing.show', $visit))->assertOk()->assertInertia(fn (Assert $p) => $p->has('billing.invoice.lines', 1));
        }
    }
}
