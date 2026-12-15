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
        $this->assertContains('/registration?tab=dispensary', $byArea['consultation']);
        $this->assertContains('/registration?tab=billing', $byArea['billing']);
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
        $named = ['My day', 'Approvals', 'Registration board', 'Check-in requests', 'Patients', 'Consultation queue', 'Dispensary board', 'Dispensary settings', 'Waiting-room display', 'Display settings', 'Billing desk', 'Awaiting billing', 'Collect and close', 'Panel claims', 'Panel setup', 'Stock', 'Stock movement', 'Purchasing', 'PO receiving', 'Stock control', 'Sales & cost', 'Activity', 'Setup', 'Catalogue', 'Prices', 'Dashboard', 'Time', 'Pay', 'People', 'Notices', 'Conduct', 'Insights', 'Management overview', 'Sales targets', 'Branch reports', 'AI agents', 'Clinic settings', 'Staff and access', 'Money setup', 'Compliance', 'Check-in QR links', 'Website drafts'];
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
        $inventory = collect(app(ShellMenu::class)->for($store))->firstWhere('key', 'inventory');
        // STK-66b (owner, 15 Dec 2026): the SKU list (Masterlist) is a Stock tab, so a Store Admin, whose only Catalogue
        // page was the SKU list, reaches it from the Stock hub tabs and has no Catalogue row.
        // Menu 2 (15 Dec 2026): Stock movement (Update stock, Transfer stock) sits between Stock and Purchasing, and
        // "Other branches" and the Central store light it, not Purchasing.
        // Menu 4 (owner pick C, 15 Dec 2026): PO receiving sits between Purchasing and Stock control; Menu 5 renamed Safety to Stock control; Menu 6 adds Sales & cost.
        $this->assertSame(['Stock', 'Stock movement', 'Purchasing', 'PO receiving', 'Stock control', 'Sales & cost', 'Activity', 'Setup'], array_column($inventory['sections'], 'title'));
        $this->assertSame(['/inventory/receiving'], array_column($inventory['sections'][3]['links'], 'href'));
        $this->assertSame(['/inventory/receiving-log'], $inventory['sections'][3]['match']);
        $this->assertSame(['/inventory'], array_column($inventory['sections'][0]['links'], 'href'));
        $this->assertSame(['/inventory/update-stock', '/inventory/transfers'], array_column($inventory['sections'][1]['links'], 'href'));
        // Menu 6 (owner, 15 Dec 2026): a Store Admin opens Sales & cost on Not moving, the only tab they may open there.
        $this->assertSame(['/inventory/stock-health'], array_column($inventory['sections'][5]['links'], 'href'));
        $this->assertSame(['/inventory/payer-mix'], $inventory['sections'][5]['match']);
        $this->assertContains('/inventory/central-store', $inventory['sections'][1]['match']);
        $this->assertContains('/inventory/rfqs', $inventory['sections'][2]['match']);

        $director = $this->actor('director');
        $this->selectBranch($director);
        $this->assertSame(['today', 'front_desk', 'consultation', 'billing', 'inventory', 'hr', 'reports', 'settings'], array_column(app(ShellMenu::class)->for($director), 'key'));
    }
}
