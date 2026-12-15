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
const stock = hubs.slice(
    hubs.indexOf('stock: {'),
    // Menu 2 (15 Dec 2026): Stock movement now follows the Stock hub.
    hubs.indexOf('movement: {'),
);

test('the Stock row has four main tabs in order, then the More tabs', () => {
    const labels = [...stock.matchAll(/label: '([^']+)'/g)].map((m) => m[1]);
    assert.deepEqual(labels, [
        'Stock',
        'Live stock',
        'Masterlist',
        // Inventory rebuild, Menu 1 (owner, 15 Dec 2026): the prototype's name for this tab.
        'Batch & expiry',
        'Batch holds',
        // Menu 6 (owner, 15 Dec 2026): Not moving, Stock value and Medicine sales moved to Sales & cost.
        // Menu 5 (owner, 15 Dec 2026): Counts and Write-offs moved to Stock control.
        // Menu 8 (owner, 15 Dec 2026): Readiness moved to Setup.
        'Treatment usage',
    ]);
    assert.equal([...stock.matchAll(/more: true/g)].length, 1);
    assert.match(
        stock,
        /key: 'holds',[\s\S]{0,120}href: '\/inventory\/batch-holds',\s+anyOf: VIEW,\s+under: 'review'/,
    );
});

test('SKUs and Batch holds left the Catalogue and Safety rows', () => {
    const rest = hubs.slice(hubs.indexOf('purchasing: {'));
    assert.doesNotMatch(rest, /\/inventory\/skus|\/inventory\/batch-holds/);
});

test('the tab row hides More and second-row tabs, and lists the rest in a More menu', () => {
    assert.match(
        tabs,
        /\(tab\) => !tab\.under && \(!tab\.more \|\| tab\.key === props\.current\)/,
    );
    assert.match(tabs, /data-testid="inventory-hub-more"/);
    assert.match(tabs, /data-testid="inventory-hub-sub"/);
    assert.match(
        read('resources/js/pages/Inventory/BatchHolds.vue'),
        /<InventoryHubTabs hub="stock" current="review" sub="holds" \/>/,
    );
});
