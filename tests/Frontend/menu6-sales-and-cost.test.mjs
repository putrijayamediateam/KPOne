import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

// Menu 6 (owner pick C, 15 Dec 2026): Sales & cost holds four tabs; Self pay vs panel shows a split bar, the cards
// and the forecast, with no layout switch left behind.
// Slice 2 (owner, 18 Dec 2026): the four Sales & cost pages are the Reports menu's Inventory reports, then Records;
// slice 4 (owner, 18 Dec 2026) puts the dashboard first.
test('Inventory reports has the dashboard, its four sales and cost tabs in order, then Records', () => {
    const hubs = read('resources/js/lib/inventory-hubs.ts');
    const sales = hubs.slice(hubs.indexOf('    reports: {'));
    assert.deepEqual(
        [...sales.matchAll(/label: '([^']+)',\s+href/g)].map((m) => m[1]),
        [
            'Dashboard',
            'Cost & margin',
            'Medicine sales',
            'Self pay vs panel',
            'Not moving',
            // Owner, 19 Dec 2026: Stock management from Counts; Other branches and Receiving log from the Central store tab.
            'Stock management',
            'Other branches',
            'Receiving log',
            'Records',
        ],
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
