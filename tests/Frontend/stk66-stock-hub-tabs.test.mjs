// STK-66 (owner, 11 Dec 2026, inventory prototype review answer 2; owner pick A, 15 Dec 2026): one Stock tab row with
// four tabs (Live stock, Masterlist, Expiry and batches, Not moving), the other Stock pages behind More, and Batch holds
// as a second-row tab of Expiry and batches. Every page keeps its own address, data and permission checks.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const hubs = read('resources/js/lib/inventory-hubs.ts');
const tabs = read('resources/js/components/inventory/InventoryHubTabs.vue');
// Inventory build, slice 2 (owner, 18 Dec 2026, the prototype's tabs): Inventory has five main tabs, and the Stock tab's
// pages are a second row of pills; the More menu and the third row are gone.
const stock = hubs.slice(
    hubs.indexOf("key: 'stock',"),
    hubs.indexOf("key: 'purchasing',"),
);

test('the Stock tab lists its pages in order', () => {
    const labels = [...stock.matchAll(/label: '([^']+)'/g)].map((m) => m[1]);
    assert.deepEqual(labels, [
        'Stock',
        'Stock list',
        'Reorder levels',
        'Holds & recalls',
        // Owner, 28 Dec 2026: no hidden pages.
        'Low stock and expiry',
    ]);
    assert.deepEqual(
        [
            ...hubs.matchAll(
                /^ {12}\{\n {16}key: '([^']+)',\n {16}label: '([^']+)'/gm,
            ),
        ]
            .slice(0, 5)
            .map((m) => m[2]),
        ['Stock', 'Purchasing', 'Central store', 'Counts', 'Setup'],
    );
});

// Owner pick B, 28 Dec 2026: the SKU list is no tab; All SKUs and Edit SKU on Product & service open it as a pop-up.
test('the SKU list opens from Product & service, not from a tab', () => {
    assert.doesNotMatch(hubs, /\/inventory\/skus/);
    const medicines = read('resources/js/pages/Medicine/Index.vue');
    assert.match(
        medicines,
        /v-if="setup\.canViewSkus"[\s\S]{0,500}data-testid="medicine-all-skus"/,
    );
    assert.match(
        medicines,
        /v-if="setup\.canEditSkus"[\s\S]{0,500}data-testid="medicine-sku-edit"/,
    );
    assert.match(medicines, /<AllSkusDialog/);
});

test('main tabs are underlined in blue, the pages are a second row of pills, and there is no More menu', () => {
    assert.match(tabs, /data-testid="inventory-main-tabs"/);
    assert.match(tabs, /'border-primary text-primary'/);
    assert.match(tabs, /<SlidingPill/);
    assert.doesNotMatch(tabs, /inventory-hub-more|inventory-hub-sub/);
    assert.match(
        read('resources/js/pages/Inventory/BatchHolds.vue'),
        /<InventoryHubTabs hub="stock" current="review" sub="holds" \/>/,
    );
});
