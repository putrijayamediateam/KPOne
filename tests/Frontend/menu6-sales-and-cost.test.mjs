import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

// Menu 6 (owner pick C, 15 Dec 2026): Sales & cost holds four tabs; Self pay vs panel shows a split bar, the cards
// and the forecast, with no layout switch left behind.
test('Sales & cost has its four tabs in order', () => {
    const hubs = read('resources/js/lib/inventory-hubs.ts');
    const sales = hubs.slice(
        hubs.indexOf('    sales: {'),
        hubs.indexOf('    catalogue: {'),
    );
    assert.deepEqual(
        [...sales.matchAll(/label: '([^']+)',\s+href/g)].map((m) => m[1]),
        ['Cost & margin', 'Medicine sales', 'Self pay vs panel', 'Not moving'],
    );
});

test('Self pay vs panel is layout C with no preview switch', () => {
    const page = read('resources/js/pages/Inventory/PayerMix.vue');
    assert.match(page, /<InventoryHubTabs hub="sales" current="payer" \/>/);
    for (const id of ['payer-share', 'payer-cards', 'payer-forecast']) {
        assert.match(page, new RegExp(`data-testid="${id}"`), id);
    }
    assert.doesNotMatch(page, /payer-mix-look|payer-table|look ===/);
});
