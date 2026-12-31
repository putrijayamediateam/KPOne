<?php

namespace App\Domain\Access;

use App\Domain\Agents\AgentPermissions;
use App\Models\User;

/**
 * Clean Look side panel (owner, 11 Dec 2026, option C): one row per department; the open row lists that department's hubs,
 * and each hub page carries its own page tabs. Built from the same permission-filtered rows as Clinic management (never from
 * a role table), so a hub shows only when the person may open at least one of its pages, and a department with no hub is
 * left out. Home (My day and the approvals) is always first. Reading only; nothing is cached.
 */
final class ShellMenu
{
    /**
     * department key => [title, icon, hubs]; a hub is [title, hrefs]. The hubs follow
     * the hub pages' own page tabs (CollectCloseTabs, PanelHubTabs, inventory-hubs.ts, HrHubTabs, ReportNav, ClinicSettingsTabs,
     * StaffAccessTabs, MoneySetupTabs, AgentHub, WebsiteSectionNav), so every page is reachable from its hub.
     */
    private const DEPARTMENTS = [
        'today' => ['Home', 'home', [
            ['My day', ['/my-day']],
            ['Approvals', ['/approvals']],
            ['My Employment', ['/clinician-credentials/me', '/hr/records?tab=payslips']],
        ]],
        // Clinic operation build (owner, 19-20 Dec 2026, from the prototype): Front desk and Consultation are one side-panel row
        // each; Front desk's pages are pill tabs on the pages themselves (FrontDeskTabs). The Dispensary board was the
        // Registration board's Dispensing tab, so it has no row; Dispensary settings and the waiting-room display moved to
        // Settings, Clinic settings.
        'front_desk' => ['Front desk', 'clipboard', [
            // Billing and Panel build (owner, 22 Dec 2026, card A): Awaiting billing is only a Registration board tab.
            ['Registration board', ['/registration', '/registration-review', '/follow-ups', '/patients', '/registration?tab=billing']],
        ]],
        'consultation' => ['Consultation', 'stethoscope', [
            ['Consultation queue', ['/queue']],
        ]],
        // Billing and Panel build (owner, 22 Dec 2026, card A, from the prototype): two menus, Billing and Panel; each page is a
        // pill tab on the pages themselves (BillingHubTabs, PanelHubTabs).
        'billing' => ['Billing and Panel', 'receipt', [
            ['Billing', ['/financial-work', '/panel-responsibility', '/pay-later-collections', '/cash-closings', '/payment-reconciliations']],
            ['Panel', ['/panel-claims', '/panel-claims/follow-up', '/panel-invoices', '/panel-remittances', '/panel-payment-corrections', '/checkout-settings', '/panel-medicine-lists']],
        ]],
        // Inventory build, slice 2, then the owner on 18 Dec 2026 (3:39pm, from the prototype): Inventory is one side panel
        // row with three menus, Product & service (catalogue and prices), Inventory (the five page tabs of inventory-hubs.ts)
        // and Reports (the stock reports).
        'inventory' => ['Inventory', 'package', [
            ['Product & service', ['/medicines', '/clinical-services', '/catalogue/packages', '/inventory/skus']],
            ['Inventory', ['/inventory', '/inventory/update-stock', '/inventory/reorder-suggestions', '/inventory/purchase-requests', '/inventory/transfers', '/inventory/receiving', '/inventory/counts', '/inventory/setup', '/inventory/opening-import', '/inventory/readiness', '/inventory-services-settings/suppliers']],
            ['Reports', ['/inventory/dashboard', '/inventory/stock-value', '/inventory/medicine-sales', '/inventory/stock-health', '/inventory/activity']],
        ]],
        // Owner, 28 Dec 2026 (from the HR prototype): three HR menus; a person's own HR pages are My Employment, under Home.
        'hr' => ['HR', 'users', [
            ['Time and Attendance', ['/hr/dashboard', '/hr/roster', '/hr/open-shifts', '/hr/leave', '/hr/attendance']],
            ['Payroll and Claims', ['/hr/payroll', '/hr/locum-pay', '/hr/labour-cost', '/hr/claims', '/hr/ea-forms']],
            ['Employee Management', ['/hr/records', '/hr/credentials', '/clinician-credentials', '/hr/training', '/hr/applications', '/hr/incidents', '/hr/discipline', '/hr/appraisals', '/hr/memos', '/hr/sops', '/hr/letters', '/hr/messages']],
        ]],
        // Owner, 28 Dec 2026 (Reports idea 1): two rows; Management overview and Sales targets are Insights tabs (InsightsTabs).
        'reports' => ['Reports', 'chart', [
            ['Insights', ['/insights/today', '/insights/overview', '/sales-targets']],
            ['Branch reports', ['/reports/daily-summary', '/reports/transactions', '/reports/billing-detail', '/reports/panel-summary', '/reports/stock-movement']],
        ]],
        // Owner, 29 Dec 2026 (Settings prototype, pick A): three menus; their pages are the pills of SETTINGS_PILLS.
        'settings' => ['Settings', 'settings', []],
    ];

    /**
     * Settings menu => pill => [address => tab label] (owner, 29 to 31 Dec 2026). A pill with several pages shows them as
     * small tabs under it (SettingsTop.vue). HR Policies opens the first part the person may change; the HR page lists the rest.
     */
    private const SETTINGS_PILLS = [
        'Clinic settings' => [
            'Business and branches' => ['/business-details' => 'Business details', '/branches' => 'Branches'],
            'Registration' => ['/registration-settings' => 'Registration settings', '/public-checkin-links' => 'Check-in QR links'],
            'Consultation' => ['/consultation-settings' => 'Diagnosis list', '/consultation-settings/phrases' => 'Prescribing phrases', '/inventory-services-settings/medicine-details' => 'Prescribing options', '/triage-guideline' => 'Triage guideline', '/consultation-settings/review' => 'Clinical suggestions review', '/dispensary-settings' => 'Dispensary'],
            'Documents' => ['/medical-certificate-templates' => 'Documents'],
            'TV display' => ['/queue-display-settings' => 'Display settings', '/queue-display' => 'Open TV display'],
            'Payments' => ['/payment-methods' => 'Payment methods', '/billing-approval-limits' => 'Approval limits'],
            'Compliance' => ['/clinic-compliance' => 'Compliance'],
        ],
        'Staff and access' => [
            'Staff' => ['/staff' => 'Staff'],
            'User access' => ['/access-control' => 'User access'],
            'HR Policies' => self::HR_POLICIES,
            'Audit logs' => ['/audit-logs' => 'Audit logs'],
        ],
        'Website and AI' => [
            'Website' => ['/website/branch-profiles' => 'Branches', '/website/doctor-profiles' => 'Doctors', '/website/careers' => 'Careers', '/website/services' => 'Services', '/website/service-categories' => 'Service categories', '/website/promotions' => 'Promotions', '/website/activities' => 'Activities', '/website/faqs' => 'FAQs', '/website/little-shield' => 'Little Shield', '/website/media' => 'Media', '/website/releases' => 'Releases'],
            'AI agents' => ['/agents' => 'All agents', '/agents/office' => 'Agent office', '/agents/daily-summary' => 'Daily summary', '/agents/inbox' => 'Approval inbox', '/agents/connected-apps' => 'Connected apps'],
        ],
    ];

    /** Pills whose addresses are one page (owner, 31 Dec 2026), so they show no small tabs. */
    private const STACKED_PILLS = ['Business and branches'];

    /** The pill's name for a person who may open only this page of it. */
    private const ONE_PAGE_PILLS = ['/branches' => 'Branches', '/public-checkin-links' => 'Check-in QR links'];

    /** Owner, 31 Dec 2026: roles whose menu has no staff list (they could only look at it; the page itself is unchanged here). */
    private const NO_STAFF_LIST = ['ca', PermissionCatalogue::MEDICAL_ASSISTANT_ROLE, 'resident_doctor', 'marketing', 'business_development'];

    /** Inventory hub pages that are not menu rows, so the open hub still lights on them (the pages of inventory-hubs.ts). */
    /** PNL-MED-2: the Medicine lookup is a Panel claims tab with no menu row of its own. */
    // The Dispensing tab's pages (Returns to check, a dispensing case) belong to the Registration board's row.
    private const PAGE_MATCH = ['Panel' => ['/panel-medicines'], 'Billing' => ['/cash-closings/month'], 'Registration board' => ['/dispensary', '/follow-ups'],
        // Owner, 28 Dec 2026: the Insights tabs, and the two pages Branch reports borrows, light Reports and not Home.
        'Insights' => ['/insights/sales', '/insights/in-clinic', '/insights/payments', '/insights/inventory', '/insights/patients'],
        'Branch reports' => ['/panel-invoices?via=reports', '/inventory/stock-value?via=reports']];

    private const INVENTORY_MATCH = [
        'Inventory' => ['/inventory/reorder-levels', '/inventory/stock-review', '/inventory/batch-holds', '/inventory/recalls', '/inventory/treatment-usage',
            '/inventory/purchase-orders', '/inventory/rfqs', '/inventory/supplier-returns', '/inventory/supplier-invoices', '/inventory/hand-costs',
            '/inventory/central-store',
            '/inventory/writeoffs', '/inventory/controlled-register',
            '/inventory/suppliers', '/inventory/supplier-terms'],
        // Owner, 19 Dec 2026 (cards): Stock management, Other branches and the Receiving log moved to Reports.
        'Reports' => ['/inventory/payer-mix', '/inventory/stock-value', '/inventory/medicine-sales', '/inventory/stock-health',
            '/inventory/stock-control', '/inventory/branch-replenishment', '/inventory/receiving-log',
            // Owner, 21 Dec 2026 (card A): the prototype's report pills.
            '/inventory/service-performance', '/inventory/expiry-risk', '/inventory/journal-summary'],
        'Product & service' => ['/catalogue/packages', '/clinical-services', '/medicines'],
    ];

    /** HR Policies: address => [title, permission], the parts and permissions of HrHubTabs. */
    private const HR_POLICIES = [
        '/hr/leave?tab=settings' => ['Leave policy', 'hr.leave.manage.organisation'],
        '/hr/attendance?tab=settings' => ['Attendance policy', 'hr.attendance.review.organisation'],
        '/hr/roster?tab=minimums' => ['Minimum staffing', 'hr.roster.manage.organisation'],
        '/hr/payroll?tab=settings' => ['Payroll policy', 'hr.payroll.prepare.organisation'],
        '/hr/payroll?tab=tables' => ['Statutory tables', 'hr.payroll.prepare.organisation'],
        '/hr/claims?tab=settings' => ['Staff claims policy', 'hr.claims.manage.organisation'],
        '/hr/records?tab=settings' => ['Staff files policy', 'hr.records.manage.organisation'],
        '/hr/credentials?tab=settings' => ['Credential types', 'hr.credentials.manage.organisation'],
        '/hr/applications?tab=settings' => ['Job applications policy', 'hr.applications.manage.organisation'],
        '/hr/letters?tab=templates' => ['Letter templates', 'hr.letters.issue.organisation'],
        '/hr/messages?tab=settings' => ['Message channels', 'hr.messages.manage.organisation'],
        '/hr/incidents?tab=types' => ['Incident types', 'hr.incidents.manage.organisation'],
        '/hr/appraisals?tab=criteria' => ['Appraisal criteria', 'hr.appraisal.manage.organisation'],
    ];

    public function __construct(private ClinicManagementNavigation $management, private BranchAccessService $branches) {}

    /**
     * @return list<array{key: string, title: string, icon: string, href: string, sections: list<array{title: string, href: string, match: list<string>, links: list<array{title: string, href: string}>, pills?: list<array{title: string, href: string, tabs: list<array{title: string, href: string}>, stacked: bool}>}>}>
     */
    public function for(User $actor): array
    {
        $links = [];
        // The TV account is refused My day (MyDayController::show), so the panel must not offer it a link that opens a 403 dialog.
        // The same check as the controller, so the two cannot drift (a test opens the page for both kinds of account).
        if (! $actor->hasRole(PermissionCatalogue::QUEUE_DISPLAY_ROLE)) {
            $links[] = ['title' => 'My day', 'href' => route('my-day', absolute: false)];
        }
        // Setup opens the first of its tabs the person may open (inventory-hubs.ts), so its stock steps come before the catalogue
        // links of Clinic Management that share the row.
        if ($this->branches->activeBranch($actor) !== null && $actor->can('inventory.view.branch')) {
            // Owner, 18 Dec 2026: the Inventory menu opens on the Stock list and Reports on the dashboard, as in the prototype.
            $links[] = ['title' => 'Stock', 'href' => '/inventory'];
            $links[] = ['title' => 'Inventory reports', 'href' => '/inventory/dashboard'];
            $links[] = ['title' => 'Setup', 'href' => $actor->can('inventory.references.manage.organisation') ? '/inventory/setup' : ($actor->can('inventory.opening_balance.branch') ? '/inventory/opening-import' : '/inventory/readiness')];
        }
        foreach ($this->management->groupsForMenu($actor) as $group) {
            foreach ($group['links'] as $link) {
                $links[] = ['title' => $link['title'], 'href' => $link['href']];
            }
        }

        // The Awaiting billing board is a tab of the Registration board, so no Clinic Management row names it: it sits in the
        // Registration board row, behind the permission of the tab itself.
        if ($actor->can('visits.view.branch') && $actor->can('billing.view.branch')) {
            $links[] = ['title' => 'Awaiting billing', 'href' => route('registration.index', ['tab' => 'billing'], absolute: false)];
        }
        // The inventory hubs open with the stock view (inventory-hubs.ts: the same check as Stock).
        if ($this->branches->activeBranch($actor) !== null && $actor->can('inventory.view.branch')) {
            $links[] = ['title' => 'Update stock', 'href' => '/inventory/update-stock'];
            $links[] = ['title' => 'Purchasing', 'href' => '/inventory/reorder-suggestions'];
            $links[] = ['title' => 'Central store', 'href' => '/inventory/transfers'];
            $links[] = ['title' => 'Supplier deliveries', 'href' => '/inventory/receiving'];
            $links[] = ['title' => 'Counts', 'href' => '/inventory/counts'];
            // Product & service: every stock holder sees the SKU list (Masterlist).
            $links[] = ['title' => 'Masterlist', 'href' => '/inventory/skus'];
            // Slice 4 (owner, 18 Dec 2026): Inventory reports opens on the dashboard, which every stock holder may see.
            $links[] = ['title' => 'Inventory reports', 'href' => '/inventory/dashboard'];
            $links[] = ['title' => 'Records', 'href' => '/inventory/activity'];
        }

        // Owner, 29 Dec 2026: everyone has a visible way to their own payslips, the people who manage HR included.
        if ($this->branches->activeBranch($actor) !== null && $actor->can('hr.records.view.own')) {
            $links[] = ['title' => 'My payslips', 'href' => '/hr/records?tab=payslips'];
        }

        foreach (self::HR_POLICIES as $href => [$title, $permission]) {
            if ($actor->can($permission)) {
                $links[] = ['title' => $title, 'href' => $href];
            }
        }

        // Two pages that open from a tab only: the clinic settings permission opens the phrases, the connector its own page.
        if (in_array('/consultation-settings', array_column($links, 'href'), true)) {
            $links[] = ['title' => 'Prescribing phrases', 'href' => '/consultation-settings/phrases'];
        }
        if ($actor->can(AgentPermissions::CONNECTOR_USE)) {
            $links[] = ['title' => 'Connected apps', 'href' => '/agents/connected-apps'];
        }
        // Owner, 31 Dec 2026: these roles can only look at the staff list, so it leaves their menu.
        if ($actor->hasAnyRole(self::NO_STAFF_LIST)) {
            $links = array_filter($links, static fn (array $link): bool => $link['href'] !== '/staff');
        }

        /** @var array<string, array<string, list<array{title: string, href: string}>>> $placed */
        $placed = [];
        $settings = [];
        foreach ($links as $link) {
            $place = $this->hubOf($link['href']);
            if ($place === null) {
                $settings[$link['href']] ??= $link;

                continue;
            }
            [$key, $hub] = $place;
            if ($key === 'hr' && ! $this->managesHrPage($actor, $link['href'])) {
                [$key, $hub] = ['today', 'My Employment'];
            }
            if (! in_array($link['href'], array_column($placed[$key][$hub] ?? [], 'href'), true)) {
                $placed[$key][$hub][] = $link;
            }
        }

        $areas = [];
        foreach (self::DEPARTMENTS as $key => [$title, $icon, $hubs]) {
            $sections = $key === 'settings' ? $this->settingsMenus($settings) : [];
            // Defined hubs first, in their order; anything else that landed here keeps its own row after them.
            foreach (array_unique([...array_column($hubs, 0), ...array_keys($placed[$key] ?? [])]) as $hub) {
                if (! isset($placed[$key][$hub])) {
                    continue;
                }
                $sections[] = [
                    'title' => $hub,
                    'href' => $placed[$key][$hub][0]['href'],
                    'match' => $key === 'inventory' ? (self::INVENTORY_MATCH[$hub] ?? []) : (self::PAGE_MATCH[$hub] ?? []),
                    'links' => $placed[$key][$hub],
                ];
            }
            if ($sections !== []) {
                $areas[] = ['key' => $key, 'title' => $title, 'icon' => $icon, 'href' => $sections[0]['href'], 'sections' => $sections];
            }
        }

        return $areas;
    }

    /**
     * The Settings menus of the pages this person may open. A menu with one page carries that page's own name, so nobody opens
     * "Clinic settings" to find only Branches. Every website address (a draft, the output plans) lights its menu. A page no pill names keeps its own row after them.
     *
     * @param  array<string, array{title: string, href: string}>  $links  by address
     * @return list<array{title: string, href: string, match: list<string>, links: list<array{title: string, href: string}>, pills: list<array{title: string, href: string, tabs: list<array{title: string, href: string}>, stacked: bool}>}>
     */
    private function settingsMenus(array $links): array
    {
        $menus = [];
        foreach (self::SETTINGS_PILLS as $menu => $pills) {
            $shown = [];
            $own = [];
            foreach ($pills as $title => $pages) {
                $tabs = [];
                foreach ($pages as $href => $label) {
                    if (! isset($links[$href])) {
                        continue;
                    }
                    $own[] = $links[$href];
                    unset($links[$href]);
                    // "Open TV display" is a button on Display settings; a tab only for whoever has no settings page.
                    if ($href !== '/queue-display' || $tabs === []) {
                        $tabs[] = ['title' => is_array($label) ? $label[0] : $label, 'href' => $href];
                    }
                }
                if ($title === 'HR Policies') {
                    $tabs = array_slice($tabs, 0, 1);
                }
                if ($tabs !== []) {
                    $stacked = in_array($title, self::STACKED_PILLS, true);
                    $title = count($tabs) === 1 ? (self::ONE_PAGE_PILLS[$tabs[0]['href']] ?? $title) : $title;
                    $shown[] = ['title' => $title, 'href' => $tabs[0]['href'], 'tabs' => $tabs, 'stacked' => $stacked];
                }
            }
            if ($shown !== []) {
                $menus[] = ['title' => count($shown) === 1 ? $shown[0]['title'] : $menu, 'href' => $own[0]['href'], 'match' => $menu === 'Website and AI' ? ['/website'] : [], 'links' => $own, 'pills' => $shown];
            }
        }
        foreach ($links as $link) {
            $menus[] = ['title' => $link['title'], 'href' => $link['href'], 'match' => [], 'links' => [$link], 'pills' => []];
        }

        return $menus;
    }

    /** HrHubTabs' rule: whoever holds an organisation permission of an HR page manages it; for anyone else it is their own. */
    private function managesHrPage(User $actor, string $href): bool
    {
        $prefix = match ($href) {
            '/hr/dashboard', '/hr/ea-forms', '/clinician-credentials' => null, // no "own" half: whoever sees the link manages it
            '/hr/appraisals' => 'hr.appraisal.',
            '/hr/training' => 'hr.records.manage.', // training records go with the staff files
            default => 'hr.'.str_replace('-', '_', basename($href)).'.',
        };

        return $prefix === null || $actor->getAllPermissions()->contains(fn ($p): bool => str_starts_with($p->name, $prefix) && str_ends_with($p->name, '.organisation'));
    }

    /** @return array{0: string, 1: string}|null */
    private function hubOf(string $href): ?array
    {
        foreach (self::DEPARTMENTS as $key => [, , $hubs]) {
            foreach ($hubs as [$hub, $hrefs]) {
                foreach ($hrefs as $candidate) {
                    if ($href === $candidate) {
                        return [$key, $hub];
                    }
                }
            }
        }

        return null;
    }
}
