// Classic only, CO-6: the Classic half of v2-inventory-home.test.mjs, kept when its V2 page was removed: every statement that
// read a deleted V2 file was removed and the remaining assertions are unchanged; tests are retitled for Classic.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const classic = read('resources/js/pages/Inventory/Index.vue');

// Page 44 (owner, 8 Dec 2026: four hubs): the 16 shared links and the three guarded ones are hub tabs now; the Stock
// page shows its hub's tabs and links to the other hubs.
test('Classic Inventory home keeps its 13 task links in order', () => {
    const hubs = read('resources/js/lib/inventory-hubs.ts');
    const hrefs = [...hubs.matchAll(/href: '(\/inventory\/[a-z-]+)'/g)].map(
        (m) => m[1],
    );
    const shared = hrefs.filter(
        (href) =>
            ![
                '/inventory/stock-value',
                '/inventory/medicine-sales',
                '/inventory/hand-costs',
                '/inventory/rfqs',
                '/inventory/central-store',
                '/inventory/opening-import',
                // Menu 2 (15 Dec 2026): new Stock movement pages.
                '/inventory/update-stock',
                '/inventory/transfers',
                // Menu 3 (15 Dec 2026): new Purchasing pages.
                '/inventory/purchase-orders',
                '/inventory/suppliers',
                // Menu 4 (15 Dec 2026): PO receiving pages.
                '/inventory/receiving',
                '/inventory/receiving-log',
                // Menu 5 (15 Dec 2026): the new Stock management tab.
                '/inventory/stock-control',
                // Menu 6 (15 Dec 2026): the new Self pay vs panel tab.
                '/inventory/payer-mix',
                // Menu 7 (15 Dec 2026): the Activity menu.
                '/inventory/activity',
                // Slice 4 (18 Dec 2026): the Reports dashboard.
                '/inventory/dashboard',
                // Menu 8 (15 Dec 2026): the Setup menu.
                '/inventory/setup',
                // Owner, 21 Dec 2026 (card A): the prototype's report pills.
                '/inventory/service-performance',
                '/inventory/expiry-risk',
                '/inventory/journal-summary',
            ].includes(href),
    );
    // UI parity (owner, 18 Dec 2026): Treatment usage and Recalls left the tab row (Stock adjustment and Holds & recalls reach them).
    // Owner, 19 Dec 2026: Readiness left the Setup pills (a button on Opening stock opens it).
    // Owner, 21 Dec 2026 (card A): the Masterlist left the tabs (it opens from a medicine's SKU card).
    // Owner, 28 Dec 2026 (no hidden pages): Treatment room use and Stock readiness are pills again, and Low stock and expiry has one.
    assert.equal(shared.length, 15);
    assert.match(classic, /<InventoryHubTabs hub="stock" current="list" \/>/);
    assert.doesNotMatch(classic, /<InventoryHubLinks/);
});

test('Classic Inventory home keeps its props', () => {
    for (const prop of [
        'inventory:',
        'operations:',
        'receiptMemoryContext:',
        'referenceData:',
        'errors?:',
    ]) {
        assert.ok(classic.includes(prop), `Classic prop ${prop}`);
    }
});

test('Classic Inventory home imports no V2 code', () => {
    assert.ok(
        !classic.includes('components/v2') &&
            !classic.includes('useInventoryHome'),
    );
});

// STK-66b (owner, 15 Dec 2026): the stock list is the Live stock table, one row per medicine.
test('Classic Inventory home shows a quantity with its stock unit', () => {
    assert.match(classic, /<LiveStockTable/);
    assert.match(
        read('resources/js/components/inventory/LiveStockTable.vue'),
        /\{\{ group\.quantity \}\} \{\{ group\.stockUnit \}\}/,
    );
});
