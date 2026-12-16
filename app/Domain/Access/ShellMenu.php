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
        'front_desk' => ['Front desk', 'clipboard', [
            ['Registration board', ['/registration']],
            ['Check-in requests', ['/registration-review']],
            ['Patients', ['/patients']],
        ]],
        'consultation' => ['Consultation', 'stethoscope', [
            ['Consultation queue', ['/queue']],
            ['Dispensary board', ['/registration?tab=dispensary']],
            ['Dispensary settings', ['/dispensary-settings']],
            ['Waiting-room display', ['/queue-display']],
            ['Display settings', ['/queue-display-settings']],
        ]],
        'billing' => ['Billing and Panel', 'receipt', [
            ['Billing desk', ['/financial-work', '/panel-responsibility']],
            ['Awaiting billing', ['/registration?tab=billing']],
            ['Collect and close', ['/pay-later-collections', '/cash-closings', '/payment-reconciliations']],
            ['Panel claims', ['/panel-claims', '/panel-claims/follow-up', '/panel-invoices', '/panel-remittances', '/panel-payment-corrections']],
            ['Panel setup', ['/checkout-settings', '/panel-price-changes', '/panel-medicine-lists']],
        ]],
        'inventory' => ['Inventory', 'package', [
            ['Stock', ['/inventory', '/inventory/skus', '/inventory/batch-holds']],
            ['Stock movement', ['/inventory/update-stock', '/inventory/transfers']],
            // Owner, 16 Dec 2026: the row opens Reorder suggestions, the hub's first tab (the basket page).
            ['Purchasing', ['/inventory/reorder-suggestions', '/inventory/purchase-requests']],
            // Inventory rebuild, Menu 4 (owner pick C, 15 Dec 2026): PO receiving, with its log.
            ['PO receiving', ['/inventory/receiving', '/inventory/receiving-log']],
            // Menu 5 (owner, 15 Dec 2026): Stock control holds Stock take, Stock management, Losses and Safety.
            ['Stock control', ['/inventory/counts']],
            // Menu 6 (owner, 15 Dec 2026): Sales & cost; the row opens the first of its tabs the person may open.
            ['Sales & cost', ['/inventory/stock-value', '/inventory/medicine-sales', '/inventory/stock-health']],
            // Menu 7 (owner, 15 Dec 2026): Activity, the stock movement history with who made each one.
            ['Activity', ['/inventory/activity']],
            // Menu 8 (owner, 15 Dec 2026): Setup, the owner's own menu: add a medicine to stock, opening stock, readiness.
            // Option B (owner, 15 Dec 2026): the Catalogue row moved into Setup.
            ['Setup', ['/inventory/setup', '/inventory/opening-import', '/inventory/readiness', '/medicines', '/clinical-services', '/inventory-services-settings/medicine-details', '/inventory-services-settings/suppliers']],
            ['Prices', ['/pricing', '/pricing/price-check']],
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
            ['AI agents', ['/agents', '/agents/office', '/agents/daily-summary', '/agents/inbox']],
        ]],
        'settings' => ['Settings', 'settings', [
            ['Clinic settings', ['/business-details', '/registration-settings', '/consultation-settings', '/consultation-settings/review', '/triage-guideline', '/medical-certificate-templates']],
            ['Staff and access', ['/staff', '/branches', '/access-control', '/audit-logs']],
            ['Money setup', ['/payment-methods', '/billing-approval-limits']],
            ['Compliance', ['/clinic-compliance']],
            ['Check-in QR links', ['/public-checkin-links']],
            ['Website drafts', ['/website/*']],
        ]],
    ];

    /** Inventory hub pages that are not menu rows, so the open hub still lights on them (the pages of inventory-hubs.ts). */
    /** PNL-MED-2: the Medicine lookup is a Panel claims tab with no menu row of its own. */
    private const BILLING_MATCH = ['Panel claims' => ['/panel-medicines']];

    private const INVENTORY_MATCH = [
        // Menu 2 (15 Dec 2026): "Other branches need" and the Central store are Transfer stock pages.
        'Stock movement' => ['/inventory/branch-replenishment', '/inventory/central-store'],
        'Purchasing' => ['/inventory/purchase-requests', '/inventory/reorder-suggestions', '/inventory/rfqs', '/inventory/purchase-orders', '/inventory/supplier-invoices', '/inventory/suppliers', '/inventory/supplier-returns', '/inventory/supplier-terms', '/inventory/hand-costs'],
        // STK-66b: the SKU list (Masterlist) and Batch holds are Stock tabs, so they light Stock through its own /inventory link.
        'PO receiving' => ['/inventory/receiving-log'],
        'Stock control' => ['/inventory/writeoffs', '/inventory/stock-control', '/inventory/recalls', '/inventory/controlled-register'],
        'Sales & cost' => ['/inventory/payer-mix'],
        'Setup' => ['/catalogue/packages'],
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

        // The Dispensary and Awaiting billing boards are tabs of the Registration board, so no Clinic Management row names them:
        // they get their own hubs, behind the permission of the tab itself.
        if ($actor->can('visits.view.branch') && $actor->can('dispensary.view.branch')) {
            $links[] = ['title' => 'Dispensary board', 'href' => route('registration.index', ['tab' => 'dispensary'], absolute: false)];
        }
        if ($actor->can('visits.view.branch') && $actor->can('billing.view.branch')) {
            $links[] = ['title' => 'Awaiting billing', 'href' => route('registration.index', ['tab' => 'billing'], absolute: false)];
        }
        // The Purchasing and Stock control hubs open with the stock view (inventory-hubs.ts: the same check as Stock).
        if ($this->branches->activeBranch($actor) !== null && $actor->can('inventory.view.branch')) {
            $links[] = ['title' => 'Update stock', 'href' => '/inventory/update-stock'];
            $links[] = ['title' => 'Transfer stock', 'href' => '/inventory/transfers'];
            $links[] = ['title' => 'Reorder suggestions', 'href' => '/inventory/reorder-suggestions'];
            $links[] = ['title' => 'PO receiving', 'href' => '/inventory/receiving'];
            $links[] = ['title' => 'Stock control', 'href' => '/inventory/counts'];
            $links[] = ['title' => 'Sales & cost', 'href' => $actor->can('inventory.valuation.view.organisation') ? '/inventory/stock-value' : ($actor->can('inventory.medicine_sales.view.organisation') ? '/inventory/medicine-sales' : '/inventory/stock-health')];
            $links[] = ['title' => 'Activity', 'href' => '/inventory/activity'];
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
                    'match' => $key === 'inventory' ? (self::INVENTORY_MATCH[$hub] ?? []) : (self::BILLING_MATCH[$hub] ?? []),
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
