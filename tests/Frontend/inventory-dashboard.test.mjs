// Inventory build, slice 4 (owner, 18 Dec 2026): the Reports dashboard from the prototype, first in Inventory reports.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Inventory/Dashboard.vue');
const hubs = read('resources/js/lib/inventory-hubs.ts');

test('the dashboard is the first Inventory reports page, for every stock holder', () => {
    const reports = hubs.slice(hubs.indexOf('    reports: {'));
    assert.match(
        reports,
        /key: 'dashboard',\s+label: 'Dashboard',\s+href: '\/inventory\/dashboard',\s+anyOf: VIEW,/,
    );
    assert.ok(
        reports.indexOf("key: 'dashboard'") < reports.indexOf("key: 'value'"),
    );
    assert.match(page, /<InventoryHubTabs hub="sales" current="dashboard" \/>/);
    assert.match(page, /<PageHeader title="Reports">/);
});

test('sales show only when the server says so, and cost never shows', () => {
    assert.match(page, /v-if="d\.canSales"/);
    assert.match(page, /\.\.\.\(d\.value\.canSales/);
    // The page reads no cost field (the doc comment names the Cost & margin page only).
    assert.doesNotMatch(page.slice(page.indexOf('*/')), /cost/i);
});

test('the dashboard has the prototype charts, a product card and a sortable matrix with a CSV', () => {
    for (const id of [
        'dashboard-tiles',
        'dashboard-top',
        'dashboard-card',
        'dashboard-days',
        'dashboard-expiry',
        'dashboard-matrix',
        'dashboard-csv',
    ]) {
        assert.match(page, new RegExp(`data-testid="${id}"`), id);
    }

    assert.match(page, /@click="sortBy = 'days'"/);
    assert.match(page, /\/inventory\/activity\?search=/);
    // Formula-safe CSV cells, like the server downloads.
    assert.match(page, /\/\^\[=\+\\-@\\t\\r\]\//);
});
