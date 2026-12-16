// Inventory rebuild, Menu 1 (owner, 15 Dec 2026): Live stock's Move opens the stock request with that medicine, days
// of stock come from the server's 30-day use, and the shelf view marks the batch to take first at each place.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Inventory/Index.vue');
const live = read('resources/js/components/inventory/LiveStockTable.vue');
const panel = read(
    'resources/js/components/inventory/InventoryOperationsPanel.vue',
);
const shelf = read('resources/js/components/inventory/ShelfView.vue');

test('Move opens the stock request with the medicine on the first empty line', () => {
    // Menu 2 (15 Dec 2026): Move opens Transfer stock with the SKU code; the page puts it on the first line.
    assert.match(
        page,
        /\/inventory\/transfers\?medicine=\$\{encodeURIComponent\(group\.skuCode\)\}/,
    );
    assert.match(
        read('resources/js/pages/Inventory/Transfers.vue'),
        /panel\.value\?\.openStoreRequest\(props\.prefillSku\)/,
    );
    assert.match(
        panel,
        /const openStoreRequest = \(sku\?: \{ value: string; label: string \}\)/,
    );
    assert.match(
        panel,
        /stockRequest\.lines\.find\(\(row\) => row\.sku === ''\)/,
    );
    // A medicine outside the first 25 picker choices still shows its name.
    assert.match(panel, /\.\.\.pickedSkus\.value,/);
});

test('days of stock read the server value and never compute use in the browser', () => {
    assert.match(live, /daysLeft\?: number \| null/);
    assert.match(live, /'No use in 90 days'/);
    assert.doesNotMatch(live, /movements|dispensed/);
});

test('the shelf view is read only and marks the earliest usable batch per medicine and place', () => {
    assert.match(page, /\{ value: 'shelf', label: 'Shelf view' \}/);
    assert.match(shelf, /row\.available === true && !first\.has\(key\)/);
    assert.match(shelf, /label="Take first"/);
    assert.doesNotMatch(shelf, /router\.|fetch\(|emit\(/);
});

test('days of stock show in each chip and the shelf is a card per place (owner picks A)', () => {
    assert.match(live, /at\(group, place\.key\)\.daysLeft\s*!=\s*null/);
    assert.doesNotMatch(live, /DaysLayout|Days left/);
    assert.match(shelf, /data-testid="shelf-card"/);
    assert.doesNotMatch(shelf, /ShelfLayout|Shelf list/);
    assert.doesNotMatch(page, /import\.meta\.env\.DEV/);
});

// Inventory rebuild, Menu 2 (owner, 15 Dec 2026): Stock movement.
const hubs = read('resources/js/lib/inventory-hubs.ts');
const update = read('resources/js/pages/Inventory/UpdateStock.vue');
const transfers = read('resources/js/pages/Inventory/Transfers.vue');

test('Stock movement has Update stock and Transfer stock, with Other branches and the Central store under Transfer stock', () => {
    const movement = hubs.slice(
        hubs.indexOf('movement: {'),
        hubs.indexOf('purchasing: {'),
    );
    assert.deepEqual(
        [...movement.matchAll(/label: '([^']+)'/g)].map((m) => m[1]),
        [
            'Stock movement',
            'Update stock',
            'Transfer stock',
            'Other branches',
            'Central store',
        ],
    );
    assert.equal([...movement.matchAll(/under: 'transfer'/g)].length, 2);
    const purchasing = hubs.slice(hubs.indexOf('purchasing: {'));
    assert.doesNotMatch(purchasing, /branch-replenishment|central-store/);
});

test('Update stock offers only the choices the server allows and carries the medicine over', () => {
    for (const key of ['recordUsage', 'writeOff', 'count', 'report']) {
        assert.match(update, new RegExp(`allowed: props\\.can\\.${key}`));
    }

    assert.match(update, /ALL\.filter\(\(choice\) => choice\.allowed\)/);
    assert.match(update, /\/inventory\/treatment-usage/);
    assert.match(update, /\/inventory\/writeoffs/);
    assert.match(update, /\/inventory\/counts/);
    // Owner pick A (15 Dec 2026): a card per choice; the old one-form layout is gone.
    assert.match(
        update,
        /data-testid="`update-stock-choice-\$\{choice\.key\}`"/,
    );
    assert.doesNotMatch(update, /update-stock-what/);
    // Owner pick C (15 Dec 2026): medicine on the left, choices on the right; no preview switch is left.
    assert.match(update, /lg:grid-cols-\[minmax\(0,5fr\)_minmax\(0,6fr\)\]/);
    assert.doesNotMatch(update, /import\.meta\.env\.DEV|showLayoutChoice/);
});

// Menu 2 step 1 (owner, 15 Dec 2026).
const back = read('resources/js/components/inventory/BackToUpdateStock.vue');
const tabs = read('resources/js/components/inventory/InventoryHubTabs.vue');
test('Update stock: pick or scan the medicine, report a batch here, come back after saving', () => {
    assert.match(
        update,
        /<InventorySearchSelect[\s\S]*?kind="skus"[\s\S]*?context="operations"/,
    );
    assert.match(update, /<ScanInput[\s\S]*?@found="scanned"/);
    assert.match(
        update,
        /'\/inventory\/update-stock',\s+publicId === '' \? \{\} : \{ sku: String\(publicId\) \}/,
    );
    // Report an issue needs a batch, so it waits for the medicine; the server's difference state decides the menu.
    assert.match(update, /picked\.value === 'report' && !props\.medicine/);
    assert.match(update, /v-if="can\.report && row\.difference"/);
    assert.match(update, /return-to="update-stock"/);
    // The other choices open their page with the medicine and a way back.
    assert.match(update, /new URLSearchParams\(\{ from: 'update-stock' \}\)/);
    assert.match(back, /get\('from'\);[\s\S]*?=== 'update-stock'/);
    assert.match(back, /href="\/inventory\/update-stock"/);

    for (const file of ['GovernedStock', 'TreatmentUsage']) {
        assert.match(
            read(`resources/js/pages/Inventory/${file}.vue`),
            /<BackToUpdateStock \/>/,
        );
    }
});

test('Transfer stock: a count of requests waiting for you and the usable stock at the source', () => {
    assert.match(tabs, /v-if="counts\?\.\[tab\.key\]"/);
    assert.match(transfers, /:counts="\{ transfer: waiting \?\? 0 \}"/);
    assert.match(update, /:counts="\{ transfer: waiting \}"/);
    assert.match(panel, /\/inventory\/transfers\/source-stock\?location=/);
    // The server says whether the place may be seen; a hidden or failed read shows nothing.
    assert.match(panel, /read !== 'loading' && read\.visible/);
    assert.match(panel, /\.catch\(\(\) => delete sourceStock\[key\]\)/);
});

test('Transfer stock reuses the transfers panel and returns every action to itself', () => {
    assert.match(transfers, /section="transfers"\s+return-to="transfers"/);
    assert.match(panel, /from: props\.returnTo/);
    assert.doesNotMatch(page, /section === 'transfers'/);
});
