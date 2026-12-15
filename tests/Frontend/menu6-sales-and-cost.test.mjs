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
        hubs.indexOf('    activity: {'),
    );
    assert.deepEqual(
        [...sales.matchAll(/label: '([^']+)',\s+href/g)].map((m) => m[1]),
        ['Cost & margin', 'Medicine sales', 'Self pay vs panel', 'Not moving'],
    );
});

test('Self pay vs panel is layout C with no preview switch', () => {
    const page = read('resources/js/pages/Inventory/PayerMix.vue');
    assert.match(page, /<InventoryHubTabs hub="sales" current="payer" \/>/);

    for (const id of [
        'payer-figures',
        'payer-chart',
        'payer-months',
        'payer-share',
        'payer-cards',
    ]) {
        assert.match(page, new RegExp(`data-testid="${id}"`), id);
    }

    assert.doesNotMatch(page, /payer-mix-look|payer-table|look ===/);
});

// Menu 6 (owner, 15 Dec 2026): Cost & margin gains the prototype's group donut, margin health and a price per medicine.
test('Cost & margin shows value by group, margin health and each medicine price', () => {
    const page = read('resources/js/pages/Inventory/StockValue.vue');

    for (const id of [
        'valuation-groups',
        'valuation-health',
        'valuation-row-price',
    ]) {
        assert.match(page, new RegExp(`data-testid="${id}"`), id);
    }

    for (const label of [
        'Margin 30% or more',
        'Margin 10% to 30%',
        'Margin below 10%',
        'Cost or price not set',
    ]) {
        assert.ok(page.includes(label), label);
    }
});
