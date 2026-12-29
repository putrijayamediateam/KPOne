/**
 * Inventory build, slice 2 (owner, 18 Dec 2026: "masukkan code semua yg kita buat ni dalam kpjaya.com", following the
 * prototype that follows Encik Faiz's 2-menu idea): the side panel has Product & service, Inventory and Reports. Inventory
 * has five main tabs (Stock, Purchasing, Central store, Counts, Setup); the pages of one tab sit in a second row of pills.
 * Each page lists the permissions its route checks (any one opens it), so a person sees only what they may open; the
 * server still checks. Pages keep their address and still name their old hub and tab, which `legacy` maps here.
 */
export type InventoryHub =
    | 'stock'
    | 'movement'
    | 'purchasing'
    | 'receiving'
    | 'control'
    | 'sales'
    | 'activity'
    | 'setup';

/** The three side-panel menus the pages belong to. */
export type InventoryArea = 'inventory' | 'product' | 'reports';

export type InventoryPage = {
    key: string;
    label: string;
    href: string;
    // Run test (owner, 21 Dec 2026): a page the prototype has no pill for; it opens from a small link instead.
    extra?: boolean;
};

export type InventoryTabGroup = {
    key: string;
    label: string;
    href: string;
    pages: InventoryPage[];
};

type PageDef = InventoryPage & { anyOf: string[]; legacy: string[] };
type GroupDef = {
    key: string;
    label: string;
    // Owner rule (prototype, 17 Dec 2026): branch staff see the Central store tab as "Incoming".
    staffLabel?: string;
    pages: PageDef[];
};

const VIEW = ['inventory.view.branch'];
const WAREHOUSE = 'inventory.warehouse.organisation';

const AREAS: Record<InventoryArea, { label: string; groups: GroupDef[] }> = {
    inventory: {
        label: 'Inventory',
        groups: [
            {
                key: 'stock',
                label: 'Stock',
                // Owner, 18 Dec 2026 (3:39pm, from the prototype): a short Stock row. Batch & expiry
                // keeps its page and lights Stock list; Stock adjustment is the button above the list.
                pages: [
                    {
                        key: 'list',
                        label: 'Stock list',
                        href: '/inventory',
                        anyOf: VIEW,
                        legacy: ['stock.list', 'movement.update'],
                    },
                    {
                        key: 'reorder-levels',
                        label: 'Reorder levels',
                        href: '/inventory/reorder-levels',
                        anyOf: VIEW,
                        legacy: ['stock.reorder-levels'],
                    },
                    {
                        key: 'holds',
                        label: 'Holds & recalls',
                        href: '/inventory/batch-holds',
                        anyOf: VIEW,
                        legacy: ['stock.holds', 'control.recalls'],
                    },
                    // Owner, 28 Dec 2026 ("banyak lagi hidden page"): every working page has its own pill.
                    {
                        key: 'review',
                        label: 'Low stock and expiry',
                        href: '/inventory/stock-review',
                        anyOf: VIEW,
                        legacy: ['stock.review'],
                    },
                ],
            },
            {
                key: 'purchasing',
                label: 'Purchasing',
                pages: [
                    {
                        key: 'reorder',
                        label: 'Suggested order',
                        href: '/inventory/reorder-suggestions',
                        anyOf: VIEW,
                        legacy: ['purchasing.reorder'],
                    },
                    {
                        key: 'orders',
                        label: 'Purchase orders',
                        href: '/inventory/purchase-orders',
                        anyOf: VIEW,
                        // Owner, 18 Dec 2026 (card, option A): Supplier deliveries opens from a PO's Receive button.
                        legacy: ['purchasing.orders', 'receiving.deliveries'],
                    },
                    {
                        key: 'rfqs',
                        label: 'Quotations',
                        href: '/inventory/rfqs',
                        anyOf: [
                            'inventory.purchase_orders.create.organisation',
                        ],
                        legacy: ['purchasing.rfqs'],
                    },
                    // Branches never buy (owner, 17 Dec 2026): only the person who turns an old request into an order sees it.
                    {
                        key: 'requests',
                        label: 'Purchase requests',
                        extra: true,
                        href: '/inventory/purchase-requests',
                        anyOf: [
                            'inventory.purchase_requests.create.branch',
                            'inventory.purchase_orders.create.organisation',
                        ],
                        legacy: ['purchasing.requests'],
                    },
                    {
                        key: 'returns',
                        label: 'Returns',
                        href: '/inventory/supplier-returns',
                        anyOf: VIEW,
                        legacy: ['purchasing.returns'],
                    },
                    {
                        key: 'bills',
                        label: 'Supplier bills',
                        href: '/inventory/supplier-invoices',
                        anyOf: VIEW,
                        legacy: ['purchasing.bills'],
                    },
                    {
                        key: 'costs',
                        label: 'Costs to fill in',
                        href: '/inventory/hand-costs',
                        // Seeing a cost is not enough: the page is for those who enter or check one.
                        anyOf: [
                            'inventory.cost.enter.organisation',
                            'inventory.cost.check.organisation',
                        ],
                        legacy: ['purchasing.costs'],
                    },
                ],
            },
            {
                key: 'central',
                label: 'Central store',
                staffLabel: 'Incoming',
                pages: [
                    // Owner, 19 Dec 2026 (card, option A): the prototype's three pages. Other branches and Receiving log
                    // moved to Inventory reports; Supplier deliveries opens from Purchase orders.
                    {
                        key: 'central',
                        label: 'Requests from branches',
                        href: '/inventory/central-store?tab=requests',
                        anyOf: [
                            WAREHOUSE,
                            'inventory.references.manage.organisation',
                        ],
                        legacy: ['movement.central'],
                    },
                    {
                        key: 'send',
                        label: 'Send to branches',
                        href: '/inventory/central-store?tab=branches',
                        anyOf: [
                            WAREHOUSE,
                            'inventory.references.manage.organisation',
                        ],
                        legacy: ['movement.central-send'],
                    },
                    {
                        key: 'transfer',
                        label: 'On the way',
                        href: '/inventory/transfers',
                        anyOf: VIEW,
                        legacy: ['movement.transfer'],
                    },
                ],
            },
            {
                key: 'counts',
                label: 'Counts',
                pages: [
                    {
                        key: 'counts',
                        label: 'Stock take',
                        href: '/inventory/counts',
                        anyOf: VIEW,
                        legacy: ['control.counts'],
                    },
                    {
                        key: 'register',
                        label: 'Controlled',
                        href: '/inventory/controlled-register',
                        anyOf: ['inventory.controlled_register.view.branch'],
                        legacy: ['control.register'],
                    },
                    {
                        key: 'writeoffs',
                        label: 'Write-offs',
                        href: '/inventory/writeoffs',
                        anyOf: VIEW,
                        legacy: ['control.writeoffs'],
                    },
                    {
                        key: 'usage',
                        label: 'Treatment room use',
                        href: '/inventory/treatment-usage',
                        anyOf: VIEW,
                        legacy: ['stock.usage'],
                    },
                ],
            },
            {
                key: 'setup',
                label: 'Setup',
                pages: [
                    {
                        key: 'suppliers',
                        label: 'Suppliers',
                        href: '/inventory/suppliers',
                        anyOf: VIEW,
                        // Owner, 19 Dec 2026 (card, recommended): Supplier settings opens from a button on this page.
                        legacy: ['purchasing.suppliers', 'setup.suppliers'],
                    },
                    {
                        key: 'terms',
                        label: 'Pack sizes',
                        href: '/inventory/supplier-terms',
                        anyOf: VIEW,
                        legacy: ['purchasing.terms'],
                    },
                    {
                        key: 'opening',
                        label: 'Opening stock',
                        href: '/inventory/opening-import',
                        anyOf: ['inventory.opening_balance.branch'],
                        // Add medicine to stock opens from a button on this page.
                        legacy: ['setup.opening', 'setup.add'],
                    },
                    {
                        key: 'readiness',
                        label: 'Stock readiness',
                        href: '/inventory/readiness',
                        anyOf: VIEW,
                        legacy: ['setup.readiness'],
                    },
                ],
            },
        ],
    },
    product: {
        label: 'Product & service',
        groups: [
            {
                key: 'product',
                label: 'Product & service',
                pages: [
                    {
                        key: 'medicine',
                        label: 'Medicine',
                        href: '/medicines',
                        anyOf: [
                            'medicines.manage.organisation',
                            'prices.publish.organisation',
                        ],
                        legacy: ['setup.medicine'],
                    },
                    {
                        key: 'service',
                        label: 'Service',
                        href: '/clinical-services',
                        anyOf: [
                            'clinical_services.manage.organisation',
                            'prices.publish.organisation',
                        ],
                        legacy: ['setup.service'],
                    },
                    // PKG-1 (owner, 14 Dec 2026): packages, for the Director and the Administrator.
                    {
                        key: 'packages',
                        label: 'Package',
                        href: '/catalogue/packages',
                        anyOf: [
                            'catalogue.packages.manage.organisation',
                            'prices.publish.organisation',
                        ],
                        legacy: ['setup.packages'],
                    },
                ],
            },
        ],
    },
    reports: {
        label: 'Inventory reports',
        groups: [
            {
                key: 'reports',
                label: 'Reports',
                pages: [
                    // Owner, 21 Dec 2026 (card A, "Ikut prototype sebijik"): the prototype's report pills, in its order.
                    {
                        key: 'dashboard',
                        label: 'Dashboard',
                        href: '/inventory/dashboard',
                        anyOf: VIEW,
                        legacy: ['sales.dashboard'],
                    },
                    {
                        key: 'sales',
                        label: 'Product performance',
                        href: '/inventory/medicine-sales',
                        anyOf: ['inventory.medicine_sales.view.organisation'],
                        legacy: ['sales.sales'],
                    },
                    {
                        key: 'service',
                        label: 'Service performance',
                        href: '/inventory/service-performance',
                        anyOf: ['inventory.medicine_sales.view.organisation'],
                        legacy: ['sales.service'],
                    },
                    {
                        key: 'expiry',
                        label: 'Expiry risk',
                        href: '/inventory/expiry-risk',
                        anyOf: VIEW,
                        legacy: ['sales.expiry'],
                    },
                    {
                        key: 'health',
                        label: 'Slow moving',
                        href: '/inventory/stock-health',
                        anyOf: VIEW,
                        legacy: ['sales.health'],
                    },
                    {
                        key: 'management',
                        label: 'Stock take differences',
                        href: '/inventory/stock-control',
                        anyOf: ['inventory.variances.approve.branch'],
                        legacy: ['control.management'],
                    },
                    {
                        key: 'replenishment',
                        label: 'Other branches',
                        href: '/inventory/branch-replenishment',
                        anyOf: VIEW,
                        legacy: ['movement.replenishment'],
                    },
                    {
                        key: 'log',
                        label: 'Receiving log',
                        href: '/inventory/receiving-log',
                        anyOf: VIEW,
                        legacy: ['receiving.log'],
                    },
                    {
                        key: 'payer',
                        label: 'Self-pay and Panel split',
                        href: '/inventory/payer-mix',
                        anyOf: ['inventory.medicine_sales.view.organisation'],
                        legacy: ['sales.payer'],
                    },
                    {
                        key: 'value',
                        label: 'Stock value at cost',
                        href: '/inventory/stock-value',
                        anyOf: ['inventory.valuation.view.organisation'],
                        legacy: ['sales.value'],
                    },
                    {
                        key: 'journal',
                        label: 'Monthly journal summary',
                        href: '/inventory/journal-summary',
                        anyOf: ['inventory.valuation.view.organisation'],
                        legacy: ['sales.journal'],
                    },
                ],
            },
            // Prototype parity (owner, 18 Dec 2026): Reports has two tabs, Reports (the report list) and Records.
            {
                key: 'records',
                label: 'Records',
                pages: [
                    {
                        key: 'history',
                        label: 'Records',
                        href: '/inventory/activity',
                        anyOf: VIEW,
                        legacy: ['activity.history'],
                    },
                ],
            },
        ],
    },
};

/** Menu 2: the tab's note that a page was opened from Update stock (BackToUpdateStock). */
export const FROM_UPDATE_STOCK_KEY = 'kpone.inventory.from-update-stock';

/** Where a page that names its old hub and tab sits now. */
export function inventoryPlace(
    hub: InventoryHub,
    tab: string,
): { area: InventoryArea; group: string; page: string } | null {
    const id = `${hub}.${tab}`;

    for (const [area, { groups }] of Object.entries(AREAS) as Array<
        [InventoryArea, { groups: GroupDef[] }]
    >) {
        for (const group of groups) {
            const page = group.pages.find((candidate) =>
                candidate.legacy.includes(id),
            );

            if (page) {
                return { area, group: group.key, page: page.key };
            }
        }
    }

    return null;
}

export const inventoryAreaLabel = (area: InventoryArea): string =>
    AREAS[area].label;

/**
 * The tab groups of one area a person holding these permissions may open, in order, each with only its pages they may
 * open; a group opens on its first such page.
 */
export function inventoryTabGroups(
    area: InventoryArea,
    permissions: readonly string[],
): InventoryTabGroup[] {
    // Prototype: branch staff see "Incoming"; the Central store team and those who see every branch see "Central store".
    const staff =
        !permissions.includes(WAREHOUSE) &&
        !permissions.includes('inventory.stock.all_branches.view.organisation');

    // Inventory page 15 (owner, 24 Dec 2026): as in the prototype, branch staff never see Purchasing, and Setup shows them
    // only what they work on (Opening stock); the pages themselves still check permissions on the server.
    const staffHidden = (group: string, page: string) =>
        staff &&
        (group === 'purchasing' ||
            (group === 'setup' && (page === 'suppliers' || page === 'terms')));

    return AREAS[area].groups
        .map((group) => {
            const pages = group.pages
                .filter(
                    (page) =>
                        !staffHidden(group.key, page.key) &&
                        page.anyOf.some((name) => permissions.includes(name)),
                )
                .map(({ key, label, href, extra }) =>
                    extra ? { key, label, href, extra } : { key, label, href },
                );

            return {
                key: group.key,
                label:
                    staff && group.staffLabel ? group.staffLabel : group.label,
                href:
                    (pages.find((page) => !page.extra) ?? pages[0])?.href ?? '',
                pages,
            };
        })
        .filter((group) => group.pages.length > 0);
}
