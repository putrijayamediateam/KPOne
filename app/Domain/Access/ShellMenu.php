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
        'settings' => ['Settings', 'settings', [
            ['Clinic settings', ['/business-details', '/registration-settings', '/consultation-settings', '/consultation-settings/review', '/triage-guideline', '/medical-certificate-templates', '/inventory-services-settings/medicine-details', '/dispensary-settings', '/queue-display-settings', '/queue-display']],
            ['Staff and access', ['/staff', '/branches', '/access-control', '/audit-logs']],
            // Owner, 28 Dec 2026: HR Policies sits here, not on the HR pages; a row for each part the person may change.
            ['HR Policies', ['/hr/leave?tab=settings', '/hr/attendance?tab=settings', '/hr/roster?tab=minimums', '/hr/payroll?tab=settings', '/hr/payroll?tab=tables', '/hr/claims?tab=settings', '/hr/records?tab=settings', '/hr/credentials?tab=settings', '/hr/applications?tab=settings', '/hr/letters?tab=templates', '/hr/messages?tab=settings', '/hr/incidents?tab=types', '/hr/appraisals?tab=criteria']],
            ['Money setup', ['/payment-methods', '/billing-approval-limits']],
            ['Compliance', ['/clinic-compliance']],
            ['Check-in QR links', ['/public-checkin-links']],
            ['Website drafts', ['/website/*']],
            ['AI agents', ['/agents', '/agents/office', '/agents/daily-summary', '/agents/inbox']],
        ]],
    ];

    /** Inventory hub pages that are not menu rows, so the open hub still lights on them (the pages of inventory-hubs.ts). */
    /** PNL-MED-2: the Medicine lookup is a Panel claims tab with no menu row of its own. */
    // The Dispensing tab's pages (Returns to check, a dispensing case) belong to the Registration board's row.
    private const PAGE_MATCH = ['Panel' => ['/panel-medicines'], 'Billing' => ['/cash-closings/month'], 'Registration board' => ['/dispensary', '/follow-ups'],
        // Staff reports are tabs beside Labour cost.
        'Payroll and Claims' => ['/hr/reports'],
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

        /** @var array<string, array<string, list<array{title: string, href: string}>>> $placed */
        $placed = [];
        foreach ($links as $link) {
            [$key, $hub] = $this->hubOf($link['href']) ?? ['settings', $link['title']];
            if ($key === 'hr' && ! $this->managesHrPage($actor, $link['href'])) {
                [$key, $hub] = ['today', 'My Employment'];
            }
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
                    if ($href === $candidate || (str_ends_with($candidate, '*') && str_starts_with($href, rtrim($candidate, '*')))) {
                        return [$key, $hub];
                    }
                }
            }
        }

        return null;
    }
}
