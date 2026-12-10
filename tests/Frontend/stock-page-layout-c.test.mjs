// Page 44 (owner, 8 Dec 2026): four inventory hubs, and the Stock page in layout C with a full-width, at most two-line
// stock list.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Inventory/Index.vue');
const tabs = read('resources/js/components/inventory/InventoryHubTabs.vue');
const hubs = read('resources/js/lib/inventory-hubs.ts');

test('the hub tabs copy the Collect and close pills and never scroll up inside the bar', () => {
    assert.match(tabs, /<SlidingPill :remember="`inventory-\$\{hub\}`" \/>/);
    assert.match(tabs, /:href="tab\.href"\s+prefetch/);
    assert.match(
        tabs,
        /:aria-current="tab\.key === current \? 'page' : undefined"/,
    );
    // A wheel or finger over the bar once scrolled its links out of sight (the pill is taller than the bar).
    assert.match(tabs, /overflow-x-auto overflow-y-hidden/);
    assert.doesNotMatch(tabs, /font-semibold/);
});

test('four hubs, and another hub is linked only when the person may open one of its tabs', () => {
    for (const hub of ['stock', 'purchasing', 'safety', 'catalogue']) {
        assert.match(hubs, new RegExp(`\\b${hub}: \\{`));
    }

    assert.match(
        hubs,
        /return hub === current \|\| first === undefined\s+\? \[\]/,
    );
});

test('the Stock page: blue card with counts and the main buttons, then section pills', () => {
    const hero = page.slice(page.indexOf('data-testid="stock-hero"'));
    assert.match(page, /bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);
    assert.match(hero, /@click="openSection\('receive'\)"\s*>Receive delivery/);
    assert.match(page, /variant="pill"\s+@update:model-value="chooseSection"/);
    assert.match(page, /\{ value: 'receive', label: 'Receive and order' \}/);
    assert.match(page, /\{ value: 'transfers', label: 'Transfers' \}/);
    assert.match(
        page,
        /props\.referenceData\.canManage\s+\? \[\{ value: 'setup', label: 'Setup' \}\]/,
    );
    // My day's "#store-request" link opens the Transfers section.
    assert.match(page, /openingHash === '#store-request'/);
});

test('the stock list rows keep long words on one line with the full text on hover', () => {
    assert.match(
        page,
        /data-label="Medicine"\s+class="max-w-0 max-lg:max-w-none"/,
    );
    assert.match(
        page,
        /class="block truncate font-medium max-lg:whitespace-normal"/,
    );
    assert.match(page, /whitespace-nowrap! max-lg:whitespace-normal!/);
    assert.doesNotMatch(page, /<aside/);
    assert.doesNotMatch(page, /Not mapped to Medicine/);
});
