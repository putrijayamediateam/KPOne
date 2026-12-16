/**
 * Owner, 8 Dec 2026 (inventory page review): the inventory pages form four hubs. Each tab lists the permissions its
 * route checks (any one of them opens it), so a person sees only the tabs they may open; the server still checks.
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

/**
 * STK-66 (owner pick A, 15 Dec 2026): `more` tabs sit behind the More menu; an `under` tab is a second-row pill of the
 * tab it names (Batch holds under Batch & expiry), whose `subLabel` names it in that second row.
 */
export type InventoryHubTab = {
    key: string;
    label: string;
    href: string;
    more?: boolean;
    under?: string;
    subLabel?: string;
};

const VIEW = ['inventory.view.branch'];

const HUBS: Record<
    InventoryHub,
    { label: string; tabs: Array<InventoryHubTab & { anyOf: string[] }> }
> = {
    stock: {
        label: 'Stock',
        // STK-66 (owner, 11 Dec 2026, prototype review answer 2): four tabs, the rest behind More.
        tabs: [
            {
                key: 'list',
                label: 'Live stock',
                href: '/inventory',
                anyOf: VIEW,
            },
            {
                key: 'skus',
                label: 'Masterlist',
                href: '/inventory/skus',
                anyOf: VIEW,
            },
            {
                key: 'review',
                label: 'Batch & expiry',
                subLabel: 'Expiry review',
                href: '/inventory/stock-review',
                anyOf: VIEW,
            },
            {
                key: 'holds',
                label: 'Batch holds',
                href: '/inventory/batch-holds',
                anyOf: VIEW,
                under: 'review',
            },
            {
                key: 'usage',
                label: 'Treatment usage',
                href: '/inventory/treatment-usage',
                anyOf: VIEW,
                more: true,
            },
        ],
    },
    // Inventory rebuild, Menu 2 (owner, 15 Dec 2026): Update stock and Transfer stock; "Other branches" and the
    // Central store moved here from Purchasing as second-row tabs of Transfer stock.
    movement: {
        label: 'Stock movement',
        tabs: [
            {
                key: 'update',
                label: 'Update stock',
                href: '/inventory/update-stock',
                anyOf: VIEW,
            },
            {
                key: 'transfer',
                label: 'Transfer stock',
                subLabel: 'Requests and transfers',
                href: '/inventory/transfers',
                anyOf: VIEW,
            },
            {
                key: 'replenishment',
                label: 'Other branches',
                href: '/inventory/branch-replenishment',
                anyOf: VIEW,
                under: 'transfer',
            },
            {
                key: 'central',
                label: 'Central store',
                href: '/inventory/central-store',
                anyOf: [
                    'inventory.warehouse.organisation',
                    'inventory.references.manage.organisation',
                ],
                under: 'transfer',
            },
        ],
    },
    // Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): three sections, each with second-row tabs. Order holds
    // reorder, requests, quotes and purchase orders; Supplier bills holds the costs to fill in; Suppliers holds the
    // price list and returns.
    purchasing: {
        label: 'Purchasing',
        tabs: [
            {
                key: 'reorder',
                label: 'Order',
                subLabel: 'Reorder suggestions',
                href: '/inventory/reorder-suggestions',
                anyOf: VIEW,
            },
            {
                key: 'requests',
                label: 'Purchase requests',
                href: '/inventory/purchase-requests',
                anyOf: VIEW,
                under: 'reorder',
            },
            {
                key: 'rfqs',
                label: 'Quotes',
                href: '/inventory/rfqs',
                anyOf: ['inventory.purchase_orders.create.organisation'],
                under: 'reorder',
            },
            {
                key: 'orders',
                label: 'Purchase orders',
                href: '/inventory/purchase-orders',
                anyOf: VIEW,
                under: 'reorder',
            },
            {
                key: 'bills',
                label: 'Supplier bills',
                href: '/inventory/supplier-invoices',
                anyOf: VIEW,
            },
            {
                key: 'costs',
                label: 'Costs to fill in',
                href: '/inventory/hand-costs',
                anyOf: ['inventory.cost.view.organisation'],
                under: 'bills',
            },
            {
                key: 'suppliers',
                label: 'Suppliers',
                href: '/inventory/suppliers',
                anyOf: VIEW,
            },
            {
                key: 'terms',
                label: 'Price list',
                href: '/inventory/supplier-terms',
                anyOf: VIEW,
                under: 'suppliers',
            },
            {
                key: 'returns',
                label: 'Supplier returns',
                href: '/inventory/supplier-returns',
                anyOf: VIEW,
                under: 'suppliers',
            },
        ],
    },
    // Inventory rebuild, Menu 4 (owner pick C, 15 Dec 2026): PO receiving, with its log.
    receiving: {
        label: 'PO receiving',
        tabs: [
            {
                key: 'deliveries',
                label: 'Deliveries',
                href: '/inventory/receiving',
                anyOf: VIEW,
            },
            {
                key: 'log',
                label: 'Receiving log',
                href: '/inventory/receiving-log',
                anyOf: VIEW,
            },
        ],
    },
    // Inventory rebuild, Menu 5 (owner, 15 Dec 2026): Stock take, Stock management, Losses and Safety. Counts and
    // Write-offs leave the Stock tab's More menu; Recalls and the Controlled register are the Safety tab.
    control: {
        label: 'Stock control',
        tabs: [
            {
                key: 'counts',
                label: 'Stock take',
                href: '/inventory/counts',
                anyOf: VIEW,
            },
            {
                key: 'management',
                label: 'Stock management',
                href: '/inventory/stock-control',
                anyOf: ['inventory.variances.approve.branch'],
            },
            {
                key: 'writeoffs',
                label: 'Losses',
                href: '/inventory/writeoffs',
                anyOf: VIEW,
            },
            {
                key: 'recalls',
                label: 'Safety',
                subLabel: 'Recalls',
                href: '/inventory/recalls',
                anyOf: VIEW,
            },
            {
                key: 'register',
                label: 'Controlled register',
                href: '/inventory/controlled-register',
                anyOf: ['inventory.controlled_register.view.branch'],
                under: 'recalls',
            },
        ],
    },
    // Inventory rebuild, Menu 6 (owner, 15 Dec 2026): Sales & cost. Stock value, Medicine sales and Not moving leave
    // the Stock tab; Self pay vs panel is new. Costs to fill in stays under Purchasing (owner pick C, Menu 3).
    sales: {
        label: 'Sales & cost',
        tabs: [
            {
                key: 'value',
                label: 'Cost & margin',
                href: '/inventory/stock-value',
                anyOf: ['inventory.valuation.view.organisation'],
            },
            {
                key: 'sales',
                label: 'Medicine sales',
                href: '/inventory/medicine-sales',
                anyOf: ['inventory.medicine_sales.view.organisation'],
            },
            {
                key: 'payer',
                label: 'Self pay vs panel',
                href: '/inventory/payer-mix',
                anyOf: ['inventory.medicine_sales.view.organisation'],
            },
            {
                key: 'health',
                label: 'Not moving',
                href: '/inventory/stock-health',
                anyOf: VIEW,
            },
        ],
    },
    // Menu 7 (owner, 15 Dec 2026): Activity, every stock movement with who made it (the old Movements list).
    activity: {
        label: 'Activity',
        tabs: [
            {
                key: 'history',
                label: 'Stock history',
                href: '/inventory/activity',
                anyOf: VIEW,
            },
        ],
    },
    // Menu 8 (owner, 15 Dec 2026): Setup, the owner's own menu: adding a medicine to stock (the Stock page's former Setup
    // pill), the opening stock import (from Catalogue) and Pilot readiness (from Stock's More), then the catalogue.
    setup: {
        label: 'Setup',
        tabs: [
            {
                key: 'add',
                label: 'Add medicine to stock',
                href: '/inventory/setup',
                anyOf: ['inventory.references.manage.organisation'],
            },
            {
                key: 'opening',
                label: 'Opening stock',
                href: '/inventory/opening-import',
                anyOf: ['inventory.opening_balance.branch'],
            },
            {
                key: 'readiness',
                label: 'Readiness',
                href: '/inventory/readiness',
                anyOf: VIEW,
            },
            // Option B (owner, 15 Dec 2026): the Catalogue hub's tabs moved into Setup.
            {
                key: 'medicine',
                label: 'Medicine',
                href: '/medicines',
                anyOf: ['medicines.manage.organisation'],
            },
            {
                key: 'service',
                label: 'Service',
                href: '/clinical-services',
                anyOf: ['clinical_services.manage.organisation'],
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
            },
            {
                key: 'options',
                label: 'Prescribing options',
                href: '/inventory-services-settings/medicine-details',
                anyOf: ['catalogue.settings.manage.organisation'],
            },
            {
                key: 'suppliers',
                // Owner, 16 Dec 2026: not "Suppliers", which is the Purchasing tab for price lists and returns.
                label: 'Supplier settings',
                href: '/inventory-services-settings/suppliers',
                anyOf: ['catalogue.settings.manage.organisation'],
            },
        ],
    },
};

/** Menu 2: the tab's note that a page was opened from Update stock (BackToUpdateStock). */
export const FROM_UPDATE_STOCK_KEY = 'kpone.inventory.from-update-stock';

export const inventoryHubLabel = (hub: InventoryHub): string => HUBS[hub].label;

/** The tabs of one hub that a person holding these permissions may open, in order. */
export function inventoryHubTabs(
    hub: InventoryHub,
    permissions: readonly string[],
): InventoryHubTab[] {
    return HUBS[hub].tabs
        .filter((tab) => tab.anyOf.some((name) => permissions.includes(name)))
        .map(({ key, label, href, more, under, subLabel }) => ({
            key,
            label,
            href,
            more,
            under,
            subLabel,
        }));
}
