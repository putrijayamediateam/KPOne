// Inventory build, slice 4 (owner, 18 Dec 2026): the Reports dashboard from the prototype, first in Inventory reports.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Inventory/Dashboard.vue');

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
