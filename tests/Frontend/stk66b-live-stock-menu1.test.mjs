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
    assert.match(page, /openStoreRequest\(\s*group\.skuPublicId/);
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
    assert.match(live, /'No use in 30 days'/);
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
