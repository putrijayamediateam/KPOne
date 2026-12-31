<?php

namespace Tests\Feature;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\PermissionCatalogue;
use App\Domain\Organisation\Models\Branch;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;

class ClinicManagementTest extends VisitTestCase
{
    public function test_hub_returns_only_authorized_implemented_destinations_for_every_catalogue_role(): void
    {
        $permissions = [
            '/website/doctor-profiles' => ['website.content.view.organisation'],
            '/website/careers' => ['website.content.view.organisation'],
            '/website/service-categories' => ['website.content.view.organisation'],
            '/website/services' => ['website.content.view.organisation'],
            '/website/promotions' => ['website.content.view.organisation'],
            '/website/activities' => ['website.content.view.organisation'],
            '/website/little-shield' => ['website.content.view.organisation'],
            '/website/releases' => ['website.releases.prepare.organisation'],
            '/website/faqs' => ['website.content.view.organisation'],
            '/website/branch-profiles' => ['website.content.view.organisation'],
            '/website/media' => ['website.assets.manage.organisation'],
            // AG-11 (the owner's choice, 2026-11-07): the AI agent pages.
            '/agents' => ['ai_agents.view.organisation'],
            '/agents/office' => ['ai_agents.view.organisation'],
            '/agents/daily-summary' => ['ai_daily_summary.view.branch'],
            '/agents/inbox' => ['ai_proposals.view.branch'],
            '/medical-certificate-templates' => ['catalogue.settings.manage.organisation'],
            '/clinician-credentials' => ['clinician_credentials.manage.organisation'],
            '/clinician-credentials/me' => ['encounters.view.own'],
            '/registration' => ['visits.view.branch'],
            '/queue' => ['queue.view.own', 'queue.view.branch'],
            '/registration-review' => ['public_intakes.review.branch'],
            '/payment-reconciliations' => ['payments.reconcile.branch'],
            // BIL-32 (owner approved 2026-11-22): the Branch Manager opens it read only.
            '/cash-closings' => ['payments.reconcile.branch', 'payments.cash_closing.view.branch'],
            '/sales-targets' => ['sales_targets.manage.organisation'], // BIL-30, owner approved 2026-11-23
            '/insights/overview' => ['insights.overview.view.organisation'], // BIL-31, owner approved 2026-11-24
            '/approvals' => ['payments.cash_closing.approve.branch', 'inventory.supplier_invoices.approve.branch', 'inventory.purchase_orders.create.organisation', 'panel.prices.approve.organisation', 'patients.merge.approve.organisation', 'hr.leave.approve.organisation', 'hr.attendance.review.organisation', 'hr.overtime.approve.organisation', 'hr.claims.approve.organisation',
                'panel.claims.manage.branch', 'clinical_suggestions.approve.organisation'], // APPR-1a and APPR-1d, owner approved 2026-11-22; the last two from the Approvals page, 31 Dec 2026
            '/business-details' => ['catalogue.settings.manage.organisation'],
            '/public-checkin-links' => ['public_checkin_links.manage.organisation', 'public_checkin_links.manage.branch'],
            '/registration-settings' => ['catalogue.settings.manage.organisation'],
            '/consultation-settings' => ['catalogue.settings.manage.organisation'],
            '/triage-guideline' => ['triage.guideline.manage.organisation'], // TRI-1b, owner approved 2026-11-20
            '/consultation-settings/review' => ['clinical_suggestions.approve.organisation'], // SUG-1a, owner approved the permission 2026-11-25
            '/checkout-settings' => ['panels.manage.organisation'],
            '/payment-methods' => ['payment_methods.manage.organisation'],
            '/billing-approval-limits' => ['billing.approval_limits.manage.organisation'],
            '/medicines' => ['medicines.manage.organisation', 'clinical_services.manage.organisation', 'prices.publish.organisation'], // one Catalogue entry for both tabs
            '/inventory-services-settings/medicine-details' => ['catalogue.settings.manage.organisation'],
            '/inventory-services-settings/suppliers' => ['catalogue.settings.manage.organisation'],
            '/inventory' => ['inventory.view.branch'],
            // Owner, 29 Nov 2026: Returns to check and Waiting for doctor's check are in no hub row any more (the pages stay).
            '/dispensary-settings' => ['dispensary.settings.manage.branch'],
            '/patients' => ['patients.search.organisation'],
            '/financial-work' => ['finance.work.view.branch'],
            '/pay-later-collections' => ['outstanding.view.branch'],
            '/queue-display-settings' => ['queue_display.manage.organisation', 'queue_display.manage.branch'],
            '/queue-display' => ['queue.display.branch', 'queue_display.manage.organisation', 'queue_display.manage.branch'],
            '/insights/today' => ['insights.view.organisation'],
            '/reports/transactions' => ['reports.transactions.view.branch'],
            '/reports/stock-movement' => ['reports.stock_movement.view.branch'],
            '/reports/panel-summary' => ['reports.panel_summary.view.branch'],
            '/reports/daily-summary' => ['reports.daily_summary.view.branch'],
            '/reports/billing-detail' => ['reports.patient_billing.view.branch'],
            '/panel-claims' => ['panel.claims.manage.branch'],
            '/panel-claims/follow-up' => ['panel.claims.manage.branch'],
            '/panel-remittances' => ['panel.remittances.record.branch'],
            '/panel-medicine-lists' => ['panel.prices.propose.organisation', 'panel.prices.approve.organisation'],
            '/panel-payment-corrections' => ['panel.claim_payments.reverse.branch'],
            '/panel-responsibility' => ['panel.work.view.branch'],
            '/panel-invoices' => ['panel.invoices.export.branch'],
            '/hr/dashboard' => ['hr.roster.manage.organisation', 'hr.attendance.review.organisation', 'hr.leave.manage.organisation'],
            '/hr/roster' => ['hr.roster.manage.organisation', 'hr.roster.approve.organisation', 'hr.roster.view.own'],
            '/hr/leave' => ['hr.leave.request.own', 'hr.leave.approve.organisation', 'hr.leave.manage.organisation'],
            '/hr/attendance' => ['hr.attendance.clock.own', 'hr.attendance.review.organisation'],
            '/hr/records' => ['hr.records.view.own', 'hr.records.view.organisation'],
            '/hr/credentials' => ['hr.credentials.view.own', 'hr.credentials.manage.organisation'],
            '/hr/training' => ['hr.records.view.own', 'hr.records.manage.organisation'],
            '/hr/sops' => ['hr.sops.acknowledge.own', 'hr.sops.manage.organisation'],
            '/hr/memos' => ['hr.memos.read.own', 'hr.memos.publish.organisation'],
            '/hr/letters' => ['hr.records.view.own', 'hr.letters.issue.organisation'],
            '/hr/appraisals' => ['hr.appraisal.view.own', 'hr.appraisal.manage.organisation'],
            '/hr/incidents' => ['hr.incidents.report.own', 'hr.incidents.manage.organisation'],
            '/hr/open-shifts' => ['hr.open_shifts.request.own', 'hr.open_shifts.manage.organisation'],
            '/hr/locum-pay' => ['hr.locum_pay.view.own', 'hr.locum_pay.manage.organisation', 'hr.locum_pay.finance.organisation'],
            '/hr/labour-cost' => ['hr.labour_cost.view.organisation'],
            '/hr/discipline' => ['hr.discipline.manage.organisation'],
            '/hr/claims' => ['hr.claims.submit.own', 'hr.claims.approve.organisation', 'hr.claims.pay.organisation', 'hr.claims.manage.organisation'],
            '/hr/ea-forms' => ['hr.payroll.prepare.organisation'],
            '/hr/payroll' => ['hr.payroll.prepare.organisation', 'hr.payroll.export.organisation'],
            '/clinic-compliance' => ['compliance.licences.manage.organisation', 'compliance.fridge.manage.organisation', 'compliance.checklists.manage.organisation', 'compliance.audits.perform.branch'],
            '/fridge-log' => ['compliance.fridge.manage.organisation', 'compliance.fridge.record.branch', 'compliance.fridge.review.branch'],
            '/hr/applications' => ['hr.applications.manage.organisation'],
            '/hr/messages' => ['hr.messages.receive.own', 'hr.messages.manage.organisation'],
            '/staff' => ['staff.view.own', 'staff.view.branch', 'staff.view.organisation'],
            '/branches' => ['branches.view.branch', 'branches.view.organisation'],
            '/access-control' => ['access.view.organisation'],
            '/audit-logs' => ['audit.view.organisation'],
        ];
        foreach (array_keys(PermissionCatalogue::roles()) as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $expected = collect($permissions)->filter(fn ($abilities) => $actor->hasAnyPermission($abilities))
                ->keys()->sort()->values()->all();
            if (! $actor->hasAnyPermission(['billing.view.branch', 'billing.summary.branch'])) {
                $expected = array_values(array_diff($expected, ['/financial-work', '/panel-responsibility']));
            }
            // Owner, 31 Dec 2026: these five roles keep their staff permissions, but the Staff page is not theirs to open.
            if (in_array($role, ['ca', 'medical_assistant', 'resident_doctor', 'marketing', 'business_development'], true)) {
                $expected = array_values(array_diff($expected, ['/staff']));
            }
            $this->get('/clinic-management')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('ClinicManagement/Index')
                ->where('workspace.navigation.clinicManagement', true)
                ->where('groups', function ($groups) use ($expected): bool {
                    $actual = collect($groups)->flatMap(fn ($group) => $group['links'])->pluck('href')->unique()->sort()->values()->all();
                    $this->assertSame($expected, $actual);
                    foreach ($groups as $group) {
                        $this->assertNotEmpty($group['links']);
                        $this->assertSame(['title', 'icon', 'links'], array_keys($group));
                        foreach ($group['links'] as $link) {
                            $this->assertSame(['title', 'description', 'href'], array_keys($link));
                            $this->assertNotEmpty($link['description']);
                        }
                    }

                    return true;
                })
                ->missing('patients')->missing('visits')->missing('records')->missing('financial')->missing('letterhead'));
        }
    }

    public function test_administrative_roles_receive_no_patient_destinations_or_patient_queries(): void
    {
        $patient = $this->patient(overrides: ['full_name' => 'Synthetic Hub Privacy Sentinel']);
        foreach (['administrator', 'technical_admin'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->get('/clinic-management')->assertOk();
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $response->assertDontSee($patient->full_name)->assertDontSee($patient->patient_number);
            $response->assertInertia(fn (Assert $page) => $page->where('groups', function ($groups): bool {
                $hrefs = collect($groups)->flatMap(fn ($group) => $group['links'])->pluck('href')->all();
                foreach (['/patients', '/financial-work', '/panel-invoices', '/panel-claims', '/panel-responsibility', '/registration', '/queue', '/registration-review', '/payment-reconciliations'] as $denied) {
                    $this->assertNotContains($denied, $hrefs);
                }

                return true;
            }));
            foreach ($queries as $query) {
                $this->assertDoesNotMatchRegularExpression('/from\s+["`]?patients["`]?\b/i', $query['query']);
            }
            $this->get('/patients')->assertForbidden();
        }
    }

    public function test_foreign_branch_context_cannot_be_used_by_the_hub_or_destination(): void
    {
        $actor = $this->actor('ca');
        $foreign = Branch::query()->where('organisation_id', $this->organisation->id)->whereKeyNot($this->branch->id)->firstOrFail();
        $this->selectBranch($actor, $foreign);
        $this->get('/clinic-management')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('branchContext.active.id', $this->branch->id));
        $this->get('/queue-display-settings')->assertForbidden();
        $this->assertSame($this->branch->id, app(BranchAccessService::class)->activeBranch($actor)?->id);
    }

    public function test_hub_rejects_an_actor_with_no_destination_authority_and_requires_sign_in(): void
    {
        $this->get('/clinic-management')->assertRedirect('/login');
        $actor = $this->actor('ca');
        $actor->syncRoles([]);
        $actor->givePermissionTo('dashboard.view.own');
        $this->selectBranch($actor);
        $this->get('/clinic-management')->assertForbidden();
        // Page review (owner, 8 Dec 2026): with no Clinic Management page, the old /dashboard address sends the person home.
        $this->get('/dashboard')->assertRedirectToRoute('my-day');
        $this->get('/my-day')->assertInertia(fn (Assert $page) => $page->where('workspace.navigation.clinicManagement', false));
    }

    public function test_ca_supervisor_sees_queue_display_settings_but_no_longer_the_catalogues_or_pricing(): void
    {
        // Roles review (owner, 30 Nov 2026): the CA Supervisor no longer manages the catalogues or prices.
        $actor = $this->actor('ca_supervisor');
        $this->selectBranch($actor);
        $this->get('/clinic-management')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('groups', function ($groups): bool {
                $hrefs = collect($groups)->flatMap(fn ($group) => $group['links'])->pluck('href')->all();
                $this->assertContains('/queue-display-settings', $hrefs);
                foreach (['/medicines', '/clinical-services'] as $removed) {
                    $this->assertNotContains($removed, $hrefs);
                }

                return true;
            }));
        $this->get('/queue-display-settings')->assertOk();
        foreach (['/medicines', '/clinical-services'] as $destination) {
            $this->get($destination)->assertForbidden();
        }
    }

    public function test_added_links_use_the_existing_permissions_and_card_locations(): void
    {
        $actor = $this->actor('director');
        $this->selectBranch($actor);
        $this->get('/clinic-management')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('groups', function ($groups): bool {
                $cards = collect($groups)->keyBy('title');
                foreach (['In-clinic' => ['/public-checkin-links', '/billing-approval-limits'],
                    'Staff & branches' => ['/access-control'], 'Panel' => ['/panel-responsibility']] as $card => $links) {
                    foreach ($links as $link) {
                        $this->assertContains($link, collect($cards[$card]['links'])->pluck('href')->all());
                    }
                }

                return true;
            }));

        // Workspace permission alone is insufficient: the existing summary/view gate is also required.
        $actor->syncRoles([]);
        $actor->givePermissionTo('panel.work.view.branch');
        $this->get('/clinic-management')->assertForbidden();
        $this->get('/panel-responsibility')->assertForbidden();
        $actor->givePermissionTo('billing.summary.branch');
        $this->get('/clinic-management')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('groups.0.title', 'Panel')->where('groups.0.links.0.href', '/panel-responsibility'));
        $this->get('/panel-responsibility')->assertOk();
    }

    public function test_business_details_hub_link_is_visible_and_reachable_for_only_the_agreed_catalogue_roles(): void
    {
        foreach (array_keys(PermissionCatalogue::roles()) as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $allowed = in_array($role, ['director', 'administrator', 'finance_officer', 'panel_officer'], true);
            $this->get('/clinic-management')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('workspace.navigation.businessDetails', $allowed)
                ->where('groups', function ($groups) use ($allowed): bool {
                    $links = collect($groups)->flatMap(fn ($group) => $group['links'])->where('href', '/business-details');
                    $this->assertCount($allowed ? 1 : 0, $links);
                    if ($allowed) {
                        $this->assertSame('Business details', $links->sole()['title']);
                        $this->assertContains('/business-details', collect(collect($groups)->keyBy('title')['In-clinic']['links'])->pluck('href')->all());
                    }

                    return true;
                }));
            $response = $this->get('/business-details');
            if ($allowed) {
                $response->assertOk();
            } else {
                $response->assertForbidden();
            }
        }
    }

    public function test_the_two_catalogues_are_one_hub_entry_that_follows_the_existing_permissions(): void
    {
        $links = fn () => collect($this->get('/clinic-management')->assertOk()->viewData('page')['props']['groups'])->flatMap(fn ($group) => $group['links']);

        $supervisor = $this->actor('administrator'); // Roles review (30 Nov 2026): a holder of both catalogue permissions.
        $this->selectBranch($supervisor);
        $entries = $links()->where('title', 'Catalogue');
        $this->assertCount(1, $entries);
        $this->assertSame('/medicines', $entries->first()['href']);
        $this->assertNull($links()->firstWhere('title', 'Medicine catalogue'));
        $this->assertNull($links()->firstWhere('title', 'Clinical service catalogue'));

        // Only the service permission: the single entry opens the Service tab, and the medicine page stays forbidden.
        $actor = $this->actor('ca');
        $actor->givePermissionTo('clinical_services.manage.organisation');
        $this->selectBranch($actor);
        $this->assertSame('/clinical-services', $links()->firstWhere('title', 'Catalogue')['href']);
        $this->get('/medicines')->assertForbidden();
        $actor->revokePermissionTo('clinical_services.manage.organisation');
        $this->assertNull($links()->firstWhere('title', 'Catalogue'));
    }

    public function test_business_details_hub_link_uses_the_existing_permission_rather_than_a_role_name(): void
    {
        $actor = $this->actor('ca');
        $actor->givePermissionTo('catalogue.settings.manage.organisation');
        $this->selectBranch($actor);
        $this->get('/clinic-management')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('groups.0.links.0.href', '/business-details'));
        $this->get('/business-details')->assertOk()->assertInertia(fn (Assert $page) => $page->where('canEdit', false));
        $actor->revokePermissionTo('catalogue.settings.manage.organisation');
        $this->get('/clinic-management')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('groups', function ($groups): bool {
                $this->assertNotContains('/business-details', collect($groups)->flatMap(fn ($group) => $group['links'])->pluck('href')->all());

                return true;
            }));
        $this->get('/business-details')->assertForbidden();
    }

    public function test_daily_work_links_keep_the_existing_destination_access_for_every_role(): void
    {
        $routes = [
            '/registration' => ['visits.view.branch'],
            '/queue' => ['queue.view.own', 'queue.view.branch'],
            '/payment-reconciliations' => ['payments.reconcile.branch'],
            '/registration-review' => ['public_intakes.review.branch'],
        ];
        foreach (array_keys(PermissionCatalogue::roles()) as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            foreach ($routes as $url => $permissions) {
                $response = $this->get($url);
                if ($actor->hasAnyPermission($permissions)) {
                    if ($url === '/registration-review') {
                        $response->assertRedirect(route('registration.index', ['tab' => 'qr-intake']));
                    } else {
                        $response->assertOk();
                    }
                } else {
                    $response->assertForbidden();
                }
            }
        }
    }
}
