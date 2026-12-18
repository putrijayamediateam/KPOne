// Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): Purchasing in three sections (Order, Supplier bills,
// Suppliers), an activity strip, ticked reorder rows to a quote, purchase order or transfer request, a stock-to-keep
// choice, and the Suppliers list with credit limit, spend and amount owed.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const hubs = read('resources/js/lib/inventory-hubs.ts');
const tabs = read('resources/js/components/inventory/InventoryHubTabs.vue');
const strip = read(
    'resources/js/components/inventory/PurchasingActivityStrip.vue',
);
const reorder = read('resources/js/pages/Inventory/ReorderSuggestions.vue');
const panel = read(
    'resources/js/components/inventory/InventoryOperationsPanel.vue',
);
const suppliers = read('resources/js/pages/Inventory/PurchasingSuppliers.vue');

// Slice 2 (owner, 18 Dec 2026, the prototype's tabs): Purchasing is one main tab whose pages are a row of pills;
// the suppliers and their price list moved to Setup.
test('Purchasing lists its pages in order', () => {
    const purchasing = hubs.slice(
        hubs.indexOf("key: 'purchasing',"),
        hubs.indexOf("key: 'central',"),
    );
    assert.deepEqual(
        [...purchasing.matchAll(/label: '([^']+)'/g)].map((m) => m[1]),
        [
            'Purchasing',
            'Suggested order',
            'Purchase orders',
            'Quotations',
            'Purchase requests',
            'Returns',
            'Supplier bills',
            'Costs to fill in',
        ],
    );
    assert.match(purchasing, /href: '\/inventory\/purchase-orders'/);
});

test('every Purchasing page shows the activity strip, counts only', () => {
    assert.match(
        tabs,
        /<PurchasingActivityStrip v-if="activeGroup\?\.key === 'purchasing'" \/>/,
    );
    assert.match(
        strip,
        /requestJson<Activity>\('\/inventory\/purchasing\/activity'\)/,
    );
    assert.match(strip, /v-if="activity\.bills"/);
    assert.match(strip, /POs received \{\{ activity\.orders\.received \}\} of/);
    assert.doesNotMatch(strip, /Sen\b/);
});

test('ticked reorder rows go to a request, quote, purchase order or transfer request', () => {
    assert.match(reorder, />Request these</);
    assert.match(reorder, /url: '\/inventory\/rfqs'/);
    // UI parity (owner, 18 Dec 2026): the prototype's Create draft PO button.
    assert.match(
        reorder,
        /@click="handOver\('\/inventory\/purchase-orders'\)"\s*>Create draft PO</,
    );
    assert.match(reorder, /url: '\/inventory\/transfers'/);
    assert.match(reorder, /@click="handOver\(way\.url\)"/);
    assert.match(reorder, /aria-label="Stock to keep"/);
    assert.match(reorder, /keep: keep\.value \?\? undefined/);
    assert.match(
        panel,
        /props\.returnTo === 'purchase-orders'\)\s*\{\s*openPurchaseOrder\(props\.prefill\)/,
    );
    assert.match(
        read('resources/js/pages/Inventory/PurchaseOrders.vue'),
        /:prefill="prefill \?\? null"/,
    );
    assert.match(
        read('resources/js/pages/Inventory/Rfqs.vue'),
        /:options="line\.option \? \[line\.option\] : \[\]"/,
    );
});

test('Suppliers shows money only when the server sends it, and saves the limit back to Purchasing', () => {
    assert.match(suppliers, /v-if="suppliers\.canSeeMoney"/);
    assert.match(suppliers, /v-if="suppliers\.canEditLimit"/);
    assert.match(suppliers, /from: 'purchasing'/);
    assert.match(suppliers, /Over the credit limit/);
});
