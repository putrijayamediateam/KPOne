// Inventory build, slice 3 (owner, 18 Dec 2026, "setuju" to the prototype): the Stock list opens with a "Waiting for
// you" box, each count linking to the page where the work is done, then the alerts.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const box = read('resources/js/components/inventory/WaitingForYou.vue');
const page = read('resources/js/pages/Inventory/Index.vue');

test('the Stock list shows the Waiting for you box above the stock card', () => {
    assert.ok(page.indexOf('<WaitingForYou') > -1);
    assert.ok(
        page.indexOf('<WaitingForYou') <
            page.indexOf('data-testid="stock-hero"'),
    );
    assert.match(page, /:items="waitingForYou \?\? \[\]"/);
});

test('each waiting item links to its page; an empty list says nothing is waiting', () => {
    assert.match(box, /:href="item\.href"/);
    assert.match(box, />\s*Nothing is waiting for you\.\s*</);
    assert.match(box, /href: '\/inventory\/reorder-suggestions'/);
    assert.match(box, /href: '\/inventory\/stock-review'/);
    assert.match(box, /\.filter\(\(alert\) => alert\.count > 0\)/);
});
