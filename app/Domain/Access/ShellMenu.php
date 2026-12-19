<?php

namespace App\Domain\Access;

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
     * department key => [title, icon, hubs]; a hub is [title, hrefs]. A href ending in "*" matches by prefix. The hubs follow
     * the hub pages' own page tabs (CollectCloseTabs, PanelHubTabs, inventory-hubs.ts, HrHubTabs, ReportNav, ClinicSettingsTabs,
     * StaffAccessTabs, MoneySetupTabs, PricesTabs, AgentHub, WebsiteSectionNav), so every page is reachable from its hub.
     */
    private const DEPARTMENTS = [
        'today' => ['Home', 'home', [
            ['My day', ['/my-day']],
            ['Approvals', ['/approvals']],
        ]],
        // Clinic operation build (owner, 19-20 Dec 2026, from the prototype): Front desk and Consultation are one side-panel row
        // each; Front desk's pages are pill tabs on the pages themselves (FrontDeskTabs). The Dispensary board was the
        // Registration board's Dispensing tab, so it has no row; Dispensary settings and the waiting-room display moved to
        // Settings, Clinic settings.
        'front_desk' => ['Front desk', 'clipboard', [
            ['Registration board', ['/registration', '/registration-review', '/patients']],
        ]],
        'consultation' => ['Consultation', 'stethoscope', [
            ['Consultation queue', ['/queue']],
        ]],
        'billing' => ['Billing and Panel', 'receipt', [
            ['Billing desk', ['/financial-work', '/panel-responsibility']],
            ['Awaiting billing', ['/registration?tab=billing']],
            ['Collect and close', ['/pay-later-collections', '/cash-closings', '/payment-reconciliations']],
            ['Panel claims', ['/panel-claims', '/panel-claims/follow-up', '/panel-invoices', '/panel-remittances', '/panel-payment-corrections']],
            ['Panel setup', ['/checkout-settings', '/panel-price-changes', '/panel-medicine-lists']],
        ]],
        // Inventory build, slice 2 (owner, 18 Dec 2026, from the prototype and Encik Faiz's 2-menu idea): Product & service
        // holds the catalogue and prices; Inventory has five hubs, the same as its page tabs (inventory-hubs.ts); the stock
        // reports moved to Reports.
        'product' => ['Product & service', 'pill', [
            ['Products', ['/medicines', '/clinical-services', '/catalogue/packages', '/inventory/skus', '/inventory-services-settings/medicine-details']],
            ['Prices', ['/pricing', '/pricing/price-check']],
        ]],
        'inventory' => ['Inventory', 'package', [
            ['Stock', ['/inventory', '/inventory/update-stock']],
            ['Purchasing', ['/inventory/reorder-suggestions', '/inventory/purchase-requests']],
            ['Central store', ['/inventory/transfers', '/inventory/receiving']],
            ['Counts', ['/inventory/counts']],
            ['Setup', ['/inventory/setup', '/inventory/opening-import', '/inventory/readiness', '/inventory-services-settings/suppliers']],
        ]],
        'hr' => ['HR', 'users', [
            ['Dashboard', ['/hr/dashboard']],
            ['Time', ['/hr/roster', '/hr/open-shifts', '/hr/leave', '/hr/attendance']],
            ['Pay', ['/hr/payroll', '/hr/locum-pay', '/hr/labour-cost', '/hr/claims']],
            ['People', ['/hr/records', '/hr/credentials', '/clinician-credentials', '/clinician-credentials/me', '/hr/applications']],
            ['Notices', ['/hr/memos', '/hr/sops', '/hr/letters', '/hr/messages']],
            ['Conduct', ['/hr/incidents', '/hr/discipline', '/hr/appraisals']],
        ]],
        'reports' => ['Reports', 'chart', [
            ['Insights', ['/insights/today']],
            ['Management overview', ['/insights/overview']],
            ['Sales targets', ['/sales-targets']],
            ['Branch reports', ['/reports/daily-summary', '/reports/transactions', '/reports/billing-detail', '/reports/panel-summary', '/reports/stock-movement']],
            ['Inventory reports', ['/inventory/dashboard', '/inventory/stock-value', '/inventory/medicine-sales', '/inventory/stock-health', '/inventory/activity']],
            ['AI agents', ['/agents', '/agents/office', '/agents/daily-summary', '/agents/inbox']],
        ]],
        'settings' => ['Settings', 'settings', [
            ['Clinic settings', ['/business-details', '/registration-settings', '/consultation-settings', '/consultation-settings/review', '/triage-guideline', '/medical-certificate-templates', '/dispensary-settings', '/queue-display-settings', '/queue-display']],
            ['Staff and access', ['/staff', '/branches', '/access-control', '/audit-logs']],
            ['Money setup', ['/payment-methods', '/billing-approval-limits']],
            ['Compliance', ['/clinic-compliance']],
            ['Check-in QR links', ['/public-checkin-links']],
            ['Website drafts', ['/website/*']],
        ]],
    ];

    /** Inventory hub pages that are not menu rows, so the open hub still lights on them (the pages of inventory-hubs.ts). */
    /** PNL-MED-2: the Medicine lookup is a Panel claims tab with no menu row of its own. */
    // The Dispensing tab's pages (Returns to check, a dispensing case) belong to the Registration board's row.
    private const BILLING_MATCH = ['Panel claims' => ['/panel-medicines'], 'Registration board' => ['/dispensary']];

    private const INVENTORY_MATCH = [
        'Stock' => ['/inventory/stock-review', '/inventory/batch-holds', '/inventory/recalls', '/inventory/treatment-usage'],
        'Purchasing' => ['/inventory/purchase-orders', '/inventory/rfqs', '/inventory/supplier-returns', '/inventory/supplier-invoices', '/inventory/hand-costs'],
        'Central store' => ['/inventory/central-store', '/inventory/branch-replenishment', '/inventory/receiving-log'],
        'Counts' => ['/inventory/writeoffs', '/inventory/stock-control', '/inventory/controlled-register'],
        'Setup' => ['/inventory/suppliers', '/inventory/supplier-terms'],
        'Inventory reports' => ['/inventory/payer-mix', '/inventory/stock-value', '/inventory/medicine-sales', '/inventory/stock-health'],
        'Products' => ['/catalogue/packages', '/clinical-services', '/medicines'],
    ];

    public function __construct(private ClinicManagementNavigation $management, private BranchAccessService $branches) {}

    /**
     * @return list<array{key: string, title: string, icon: string, href: string, sections: list<array{title: string, href: string, match: list<string>, links: list<array{title: string, href: string}>}>}>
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
            $links[] = ['title' => 'Setup', 'href' => $actor->can('inventory.references.manage.organisation') ? '/inventory/setup' : ($actor->can('inventory.opening_balance.branch') ? '/inventory/opening-import' : '/inventory/readiness')];
        }
        foreach ($this->management->groupsForMenu($actor) as $group) {
            foreach ($group['links'] as $link) {
                $links[] = ['title' => $link['title'], 'href' => $link['href']];
            }
        }

        // The Awaiting billing board is a tab of the Registration board, so no Clinic Management row names it: it gets its own
        // hub, behind the permission of the tab itself.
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

        /** @var array<string, array<string, list<array{title: string, href: string}>>> $placed */
        $placed = [];
        foreach ($links as $link) {
            [$key, $hub] = $this->hubOf($link['href']) ?? ['settings', $link['title']];
            if (! in_array($link['href'], array_column($placed[$key][$hub] ?? [], 'href'), true)) {
                $placed[$key][$hub][] = $link;
            }
        }

        $areas = [];
        foreach (self::DEPARTMENTS as $key => [$title, $icon, $hubs]) {
            $sections = [];
            // Defined hubs first, in their order; anything else that landed here keeps its own row after them.
            foreach (array_unique([...array_column($hubs, 0), ...array_keys($placed[$key] ?? [])]) as $hub) {
                if (! isset($placed[$key][$hub])) {
                    continue;
                }
                $sections[] = [
                    'title' => $hub,
                    'href' => $placed[$key][$hub][0]['href'],
                    'match' => in_array($key, ['product', 'inventory', 'reports'], true) ? (self::INVENTORY_MATCH[$hub] ?? []) : (self::BILLING_MATCH[$hub] ?? []),
                    'links' => $placed[$key][$hub],
                ];
            }
            if ($sections !== []) {
                $areas[] = ['key' => $key, 'title' => $title, 'icon' => $icon, 'href' => $sections[0]['href'], 'sections' => $sections];
            }
        }

        return $areas;
    }

    /** @return array{0: string, 1: string}|null */
    private function hubOf(string $href): ?array
    {
        foreach (self::DEPARTMENTS as $key => [, , $hubs]) {
            foreach ($hubs as [$hub, $hrefs]) {
                foreach ($hrefs as $candidate) {
                    if ($href === $candidate || (str_ends_with($candidate, '*') && str_starts_with($href, rtrim($candidate, '*')))) {
                        return [$key, $hub];
                    }
                }
            }
        }

        return null;
    }
}
