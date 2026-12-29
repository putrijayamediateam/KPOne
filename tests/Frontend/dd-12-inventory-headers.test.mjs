import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const template = (source) => source.slice(source.indexOf('<template>'));

// DD-12 and DD-19 (design guide sections 4 and 15): no links above the page title, one style, and no second
// "Return to workspace" beside the header's own button.
// Page 44 (owner, 8 Dec 2026: four hubs, then layout C): the Stock page opens with its header, the other hubs' links on
// the header line and the Stock hub's page tabs; the old task-link rows are gone. Every one of the old links is still a
// hub tab, guarded by the permission its route checks.
test('the Inventory page opens with its header, then the Stock hub tabs', () => {
    const page = template(read('resources/js/pages/Inventory/Index.vue'));
    const header = page.indexOf('<PageHeader');
    assert.ok(header > -1);
    // STK-66b (owner, 15 Dec 2026): the side menu carries the hubs, so no hub link row sits between them.
    assert.doesNotMatch(page, /<InventoryHubLinks/);
    assert.ok(
        header <
            page.indexOf('<InventoryHubTabs hub="stock" current="list" />'),
    );
    assert.doesNotMatch(page, /Return to [Ww]orkspace/);
    assert.doesNotMatch(page, /aria-label="Inventory tasks"|taskGroup/);
    assert.doesNotMatch(page, /<a\s/);
    const hubs = read('resources/js/lib/inventory-hubs.ts');

    for (const href of [
        '/inventory/counts',
        '/inventory/writeoffs',
        '/inventory/batch-holds',
        '/inventory/controlled-register',
        '/inventory/purchase-requests',
        '/inventory/reorder-suggestions',
        '/inventory/branch-replenishment',
        '/inventory/supplier-invoices',
        '/inventory/supplier-returns',
        '/inventory/supplier-terms',
        // Owner, 21 Dec 2026 (card A): /inventory/skus opens from a medicine's SKU card, not a tab.
        '/inventory/stock-health',
        '/inventory/hand-costs',
        '/inventory/stock-value',
        '/inventory/medicine-sales',
    ]) {
        assert.ok(hubs.includes(`href: '${href}'`), href);
    }

    // Owner, 19 Dec 2026: Readiness opens from a button on Opening stock.
    assert.match(
        read('resources/js/pages/Inventory/OpeningImport.vue'),
        /href="\/inventory\/readiness"/,
    );

    // UI parity (owner, 18 Dec 2026): the prototype's Stock pills; the other pages stay one click away.
    assert.match(
        read('resources/js/pages/Inventory/UpdateStock.vue'),
        /href: '\/inventory\/treatment-usage'/,
    );
    assert.match(
        read('resources/js/components/inventory/HoldsRecallsSwitch.vue'),
        /href: '\/inventory\/recalls'/,
    );
    // Owner, 20 Dec 2026: no Waiting for you box on inventory pages; My day links Stock review.
    assert.match(
        read('app/Domain/DepartmentSpace/RoleHomeBranch.php'),
        /route\('inventory\.stock-review'/,
    );
});

test('DD-75: the guarded hub tabs show only to the holders of their route permission', () => {
    const hubs = read('resources/js/lib/inventory-hubs.ts');

    // Owner, 29 Dec 2026: only those who enter or check a cost see the tab; the server refuses the rest.
    assert.match(
        hubs,
        /href: '\/inventory\/hand-costs',[^\]]*anyOf: \[\s*'inventory\.cost\.enter\.organisation',\s*'inventory\.cost\.check\.organisation',\s*\]/,
    );

    for (const [href, permission] of [
        [
            '/inventory/controlled-register',
            'inventory.controlled_register.view.branch',
        ],
        ['/inventory/stock-value', 'inventory.valuation.view.organisation'],
        [
            '/inventory/medicine-sales',
            'inventory.medicine_sales.view.organisation',
        ],
    ]) {
        assert.match(
            hubs,
            new RegExp(
                `href: '${href}',\\s+anyOf: \\['${permission.replaceAll('.', '\\.')}'\\]`,
            ),
            href,
        );
    }

    assert.match(
        hubs,
        // Slice 2 (owner, 18 Dec 2026): the pages of each tab group are filtered the same way.
        /page\.anyOf\.some\(\(name\) => permissions\.includes\(name\)\)/,
    );
});

// Page 46 (owner pick C, 8 Dec 2026): Stock review became a tab of the Stock hub, so it has the hub header instead of a
// back link.
test('Stock review and Stock health are Stock hub tabs under the Stock header', () => {
    // Menu 6 (owner, 15 Dec 2026): Stock value, Medicine sales and Not moving moved to the Sales & cost hub.
    for (const [name, key, hub, title] of [
        ['StockReview', 'review', 'stock', 'Inventory'],
        ['StockHealth', 'health', 'sales', 'Reports'],
    ]) {
        const page = template(read(`resources/js/pages/Inventory/${name}.vue`));
        assert.match(page, new RegExp(`<PageHeader\\s+title="${title}"`), name);
        assert.doesNotMatch(page, /<InventoryHubLinks/, name);
        assert.ok(
            page.includes(`<InventoryHubTabs hub="${hub}" current="${key}" />`),
            name,
        );
        assert.doesNotMatch(page, /BackLink/, name);
    }
});

// Owner, 8 Dec 2026 (inventory page review): every page on a hub's tab row has the hub header and the tab row, so the
// pill slides between them; the old back link to Inventory is gone.
test('every governed Inventory page uses the hub header and the hub tab row', () => {
    for (const name of [
        'GovernedStock',
        'SupplierReturns',
        'TreatmentUsage',
        'BatchHolds',
        'Readiness',
    ]) {
        const page = template(read(`resources/js/pages/Inventory/${name}.vue`));
        assert.match(page, /<PageHeader/, name);
        assert.doesNotMatch(page, /<h1/, name);
        assert.doesNotMatch(page, /<InventoryHubLinks/, name);
        assert.match(page, /<InventoryHubTabs/, name);
        assert.doesNotMatch(page, /BackLink/, name);
        assert.doesNotMatch(page, /<nav class="flex flex-wrap gap-4">/, name);
    }
});

// Owner, 9 Dec 2026 (page review 54): the extra Stock count / Write-off button under the tab row is removed; both
// pages are already tabs on the Stock tab row.
test('Stock count and Write-off reach each other through the Stock tab row only', () => {
    const page = template(
        read('resources/js/pages/Inventory/GovernedStock.vue'),
    );
    assert.doesNotMatch(page, /aria-label="Other stock control"/);
    assert.match(
        page,
        /<InventoryHubTabs[\s\S]*?:current="stock\.mode === 'count' \? 'counts' : 'writeoffs'"/,
    );
});

// Page 44 (owner pick C, 8 Dec 2026): the three counts are tiles in the blue card, one row at every width.
test('the Inventory summary tiles sit in one row at every width, in sentence case', () => {
    const page = template(read('resources/js/pages/Inventory/Index.vue'));
    const hero = page.slice(page.indexOf('data-testid="stock-hero"'));
    assert.match(hero, /<div class="grid grid-cols-3 gap-2 sm:gap-3">/);

    for (const label of ['SKUs with stock', 'Batches', 'Expired batches']) {
        assert.match(hero, new RegExp(`>\\s*${label}\\s*</p>`), label);
    }
});
