<?php

namespace Tests\Feature\Access;

use App\Domain\Access\ShellMenu;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;

/**
 * Clean Look shell: the rail's areas and panels come from the permission-filtered Clinic Management rows, so a link shows only for
 * someone who may open its page, and an area with no visible link is left out. Today is always first.
 */
class ShellMenuTest extends VisitTestCase
{
    /** @return array<string, list<string>> */
    private function hrefsByArea(object $actor): array
    {
        $out = [];
        foreach (app(ShellMenu::class)->for($actor) as $area) {
            $out[$area['key']] = array_merge(...array_map(fn (array $s): array => array_column($s['links'], 'href'), $area['sections']));
        }

        return $out;
    }

    public function test_today_is_first_and_a_ca_gets_front_desk_and_billing_links_only_for_what_they_may_open(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $areas = app(ShellMenu::class)->for($ca);

        $this->assertSame('today', $areas[0]['key']);
        $this->assertSame('/my-day', $areas[0]['href']);
        $byArea = $this->hrefsByArea($ca);
        $this->assertContains('/registration', $byArea['front_desk']);
        // Clinic operation build (owner, 19-20 Dec 2026): the Dispensary board is the Registration board's Dispensing tab, so
        // Consultation keeps only its queue.
        $this->assertSame(['/queue'], $byArea['consultation']);
        // Billing and Panel build (owner, 22 Dec 2026, card A): Awaiting billing is a Registration board tab only.
        $this->assertContains('/registration?tab=billing', $byArea['front_desk']);
        $this->assertArrayNotHasKey('hr_admin', $byArea);
        $this->assertNotContains('/hr/payroll', array_merge(...array_values($byArea)));
    }

    public function test_a_person_with_no_clinic_pages_gets_today_only_and_every_area_has_a_link(): void
    {
        $marketing = $this->actor('marketing');
        $this->selectBranch($marketing);
        foreach (app(ShellMenu::class)->for($marketing) as $area) {
            $this->assertNotEmpty($area['href']);
            $this->assertNotEmpty($area['sections']);
            foreach ($area['sections'] as $section) {
                $this->assertNotEmpty($section['links']);
            }
        }
        $this->assertNotContains('/registration', array_merge(...array_values($this->hrefsByArea($marketing))));
    }

    public function test_the_menu_is_shared_with_every_page_as_the_shell_menu_prop(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('workspace.shellMenu.0.key', 'today')->has('workspace.shellMenu.0.sections.0.links.0.href'));
    }

    public function test_the_tv_account_gets_no_my_day_entry_and_the_page_is_refused_for_it(): void
    {
        $tv = $this->actor('queue_display');
        $this->selectBranch($tv);

        $hrefs = array_merge(...array_values($this->hrefsByArea($tv)));
        $this->assertNotContains('/my-day', $hrefs);
        $this->assertNotContains('today', array_column(app(ShellMenu::class)->for($tv), 'key'));
        foreach (app(ShellMenu::class)->for($tv) as $area) {
            $this->assertNotEmpty($area['href']);
        }
        $this->get(route('my-day'))->assertForbidden();
    }

    public function test_other_roles_keep_my_day_in_the_rail_and_can_open_it(): void
    {
        foreach (['ca', 'resident_doctor', 'director', 'marketing'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);

            $this->assertContains('/my-day', $this->hrefsByArea($actor)['today'], $role);
            $this->get(route('my-day'))->assertOk();
        }
    }

    public function test_every_menu_page_sits_in_a_named_hub_and_a_hub_opens_its_first_page(): void
    {
        $roles = ['director', 'resident_doctor', 'ca', 'ca_supervisor', 'medical_assistant', 'panel_officer', 'finance_officer', 'business_development', 'marketing', 'hr_manager', 'technical_admin', 'administrator', 'branch_manager', 'account_assistant', 'store_admin', 'locum', 'queue_display'];
        $named = ['My day', 'Approvals', 'Registration board', 'Check-in requests', 'Patients', 'Consultation queue', 'Dispensary board', 'Dispensary settings', 'Waiting-room display', 'Display settings', 'Billing', 'Panel', 'Product & service', 'Inventory', 'Reports', 'My Employment', 'Time and Attendance', 'Payroll and Claims', 'Employee Management', 'Insights', 'Management overview', 'Sales targets', 'Branch reports', 'AI agents', 'Clinic settings', 'Branches', 'Staff and access', 'Staff', 'Website and AI', 'Website'];
        foreach ($roles as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            foreach (app(ShellMenu::class)->for($actor) as $area) {
                $this->assertSame($area['sections'][0]['href'], $area['href'], $role);
                foreach ($area['sections'] as $hub) {
                    // A page with no named hub would add a long ad-hoc row; every menu page must belong to a hub page.
                    $this->assertContains($hub['title'], $named, "{$role}: {$hub['title']}");
                    $this->assertSame($hub['links'][0]['href'], $hub['href'], $role);
                }
            }
        }
    }

    public function test_the_inventory_hubs_follow_the_stock_view_and_the_director_gets_one_row_per_department(): void
    {
        $store = $this->actor('store_admin');
        $this->selectBranch($store);
        $menu = collect(app(ShellMenu::class)->for($store));
        $inventory = $menu->firstWhere('key', 'inventory');
        // Owner, 18 Dec 2026 (3:39pm, from the prototype): Inventory has three menus, Product & service, Inventory and Reports;
        // Inventory opens the Stock list and lights on every page of its five page tabs.
        $this->assertSame(['Product & service', 'Inventory', 'Reports'], array_column($inventory['sections'], 'title'));
        $this->assertSame('/inventory', $inventory['sections'][1]['href']);
        $this->assertContains('/inventory/transfers', array_column($inventory['sections'][1]['links'], 'href'));
        foreach (['/inventory/central-store', '/inventory/rfqs', '/inventory/writeoffs'] as $href) {
            $this->assertContains($href, $inventory['sections'][1]['match']);
        }
        $this->assertSame(['/inventory/skus'], array_column($inventory['sections'][0]['links'], 'href'));
        $this->assertSame(['/inventory/dashboard', '/inventory/activity'], array_column($inventory['sections'][2]['links'], 'href'));
        // Owner, 19 Dec 2026 (cards): Stock management, Other branches and the Receiving log light Reports.
        $this->assertSame(['/inventory/payer-mix', '/inventory/stock-value', '/inventory/medicine-sales', '/inventory/stock-health',
            '/inventory/stock-control', '/inventory/branch-replenishment', '/inventory/receiving-log',
            '/inventory/service-performance', '/inventory/expiry-risk', '/inventory/journal-summary'], $inventory['sections'][2]['match']);
        $this->assertNull($menu->firstWhere('key', 'product'));

        $director = $this->actor('director');
        $this->selectBranch($director);
        $this->assertSame(['today', 'front_desk', 'consultation', 'billing', 'inventory', 'hr', 'reports', 'settings'], array_column(app(ShellMenu::class)->for($director), 'key'));
    }

    public function test_hr_has_three_menus_for_whoever_manages_a_page_and_my_hr_under_home_for_a_persons_own_pages(): void
    {
        $hrefs = function (object $actor): array {
            $this->selectBranch($actor);
            $out = [];
            foreach (app(ShellMenu::class)->for($actor) as $area) {
                foreach ($area['sections'] as $hub) {
                    $out[$area['key']][$hub['title']] = array_column($hub['links'], 'href');
                }
            }

            return $out;
        };

        $hr = $hrefs($this->actor('hr_manager'));
        $this->assertSame(['Time and Attendance', 'Payroll and Claims', 'Employee Management'], array_keys($hr['hr']));
        $this->assertEqualsCanonicalizing(['/hr/dashboard', '/hr/roster', '/hr/open-shifts', '/hr/leave', '/hr/attendance'], $hr['hr']['Time and Attendance']);
        $this->assertContains('/hr/payroll', $hr['hr']['Payroll and Claims']);
        $this->assertContains('/hr/discipline', $hr['hr']['Employee Management']);
        $this->assertContains('/hr/records?tab=payslips', $hr['today']['My Employment']);

        // HR Policies opens from Settings, only for whoever may change a part of it (owner, 28 Dec 2026).
        $policies = static fn (array $menus): array => array_values(array_filter($menus['settings']['Staff and access'] ?? $menus['settings']['Staff'] ?? [], static fn (string $href): bool => str_starts_with($href, '/hr/')));
        $this->assertCount(13, $policies($hr));
        $this->assertContains('/hr/leave?tab=settings', $policies($hr));
        foreach (['ca', 'finance_officer', 'resident_doctor', 'technical_admin'] as $role) {
            $this->assertSame([], $policies($hrefs($this->actor($role))), $role);
        }

        // A CA manages no HR page: every HR link they may open is their own, in one row under Home, and nothing is lost.
        $actor = $this->actor('ca');
        $ca = $hrefs($actor);
        $this->assertArrayNotHasKey('hr', $ca);
        foreach (['/hr/roster', '/hr/leave', '/hr/attendance', '/hr/claims', '/hr/records', '/hr/records?tab=payslips'] as $href) {
            $this->assertContains($href, $ca['today']['My Employment']);
        }

        // The Finance Officer pays claims for the clinic, but their roster and leave are their own.
        $finance = $hrefs($this->actor('finance_officer'));
        $this->assertSame(['Payroll and Claims'], array_keys($finance['hr']));
        $this->assertContains('/hr/claims', $finance['hr']['Payroll and Claims']);
        $this->assertContains('/hr/roster', $finance['today']['My Employment']);
        $this->assertNotContains('/hr/claims', $finance['today']['My Employment']);
    }

    /** Owner, 29 to 31 Dec 2026 (Settings prototype): three menus, related pages as pills, a one-page menu named after its page. */
    public function test_settings_has_three_menus_whose_pills_follow_what_the_person_may_open(): void
    {
        $menus = function (string $role): array {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $settings = collect(app(ShellMenu::class)->for($actor))->firstWhere('key', 'settings');

            return array_column($settings['sections'] ?? [], null, 'title');
        };

        $director = $menus('director');
        $this->assertSame(['Clinic settings', 'Staff and access', 'Website and AI'], array_keys($director));
        $this->assertSame(['Business and branches', 'Registration', 'Consultation', 'Documents', 'TV display', 'Payments', 'Compliance'], array_column($director['Clinic settings']['pills'], 'title'));
        $this->assertSame(['Staff', 'User access', 'HR Policies', 'Audit logs'], array_column($director['Staff and access']['pills'], 'title'));
        $this->assertSame(['Business and branches', 'Registration', 'Payments'], array_column(array_filter($director['Clinic settings']['pills'], fn (array $pill): bool => $pill['stacked']), 'title'));
        $this->assertContains('/consultation-settings/phrases', array_column($director['Clinic settings']['pills'][2]['tabs'], 'href'));
        // The TV itself opens from the button on Display settings, so it is not a second tab.
        $this->assertSame(['/queue-display-settings'], array_column($director['Clinic settings']['pills'][4]['tabs'], 'href'));
        $this->assertContains('/queue-display', array_column($director['Clinic settings']['links'], 'href'));

        // Every pill opens a page the person may open.
        foreach (['director', 'ca', 'ca_supervisor', 'hr_manager'] as $role) {
            foreach ($menus($role) as $menu) {
                foreach ($menu['pills'] as $pill) {
                    foreach ($pill['tabs'] as $tab) {
                        $this->get($tab['href'])->assertOk();
                    }
                }
            }
        }

        // Owner, 31 Dec 2026: the fridge log left Compliance for Front desk, so the CA has nothing else there.
        $this->assertSame(['Branches'], array_keys($menus('ca')));
        $this->assertContains('/clinic-compliance', array_column($menus('ca_supervisor')['Clinic settings']['links'], 'href'));
        $administrator = $this->actor('administrator');
        $this->selectBranch($administrator);
        $this->assertSame('/fridge-log', collect(app(ShellMenu::class)->for($administrator))->firstWhere('key', 'front_desk')['href']);
        $this->assertSame(['Branches'], array_keys($menus('business_development')));
        foreach (['ca', 'medical_assistant', 'resident_doctor', 'marketing', 'business_development'] as $role) {
            $this->assertNotContains('/staff', array_merge(...array_map(static fn (array $menu): array => array_column($menu['links'], 'href'), array_values($menus($role)))), $role);
        }
        $this->assertContains('/staff', array_column($menus('branch_manager')['Staff']['links'], 'href'));
    }
}
