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
const tabs = read('resources/js/components/inventory/InventoryHubTabs.vue');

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

// Slice 2 (owner, 18 Dec 2026, the prototype's tabs): Update stock is a Stock page, and Transfers, Other branches and
// the Central store's requests are pages of the Central store tab (Incoming for branch staff).
test('Update stock is a Stock page; the Central store tab holds the transfers and Other branches', () => {
    const central = hubs.slice(
        hubs.indexOf("key: 'central',"),
        hubs.indexOf("key: 'counts',"),
    );
    assert.deepEqual(
        [...central.matchAll(/label: '([^']+)'/g)].map((m) => m[1]),
        [
            'Central store',
            // Owner, 19 Dec 2026 (card, option A): the prototype's three pages.
            'Requests from branches',
            'Send to branches',
            'On the way',
        ],
    );
    assert.match(central, /staffLabel: 'Incoming'/);
    // UI parity (owner, 18 Dec 2026): Stock adjustment is the Stock list's header button, as in the prototype.
    assert.match(
        read('resources/js/components/inventory/StockListBoard.vue'),
        /href="\/inventory\/update-stock"/,
    );
    const purchasing = hubs.slice(
        hubs.indexOf("key: 'purchasing',"),
        hubs.indexOf("key: 'central',"),
    );
    assert.doesNotMatch(purchasing, /branch-replenishment|central-store/);
});

test('Transfer stock: a count of requests waiting for you and the usable stock at the source', () => {
    // The page and its main tab both show the count (slice 2).
    assert.match(tabs, /v-if="count\(item\.key\)"/);
    assert.match(tabs, /v-if="groupCount\(group\.key\)"/);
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
