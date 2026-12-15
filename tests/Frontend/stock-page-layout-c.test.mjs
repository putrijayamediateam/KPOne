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

// STK-66b (owner, 15 Dec 2026): the side menu links the hubs, so the header's other-hub links are gone.
test('four hubs, and no other-hub links in the page header', () => {
    // Menu 5 (owner, 15 Dec 2026): the Safety hub became Stock control.
    // Option B (owner, 15 Dec 2026): Catalogue moved into Setup.
    for (const hub of ['stock', 'purchasing', 'control', 'setup']) {
        assert.match(hubs, new RegExp(`\\b${hub}: \\{`));
    }

    assert.doesNotMatch(hubs, /otherInventoryHubs/);
});

test('the Stock page: blue card with counts and the main buttons; Setup is its own page', () => {
    const hero = page.slice(page.indexOf('data-testid="stock-hero"'));
    assert.match(page, /bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);
    // Menu 4 (owner pick C, 15 Dec 2026): receiving moved to its own page, PO receiving.
    assert.match(
        hero,
        /href="\/inventory\/receiving"[\s\S]*?>Receive delivery/,
    );
    // Menu 8 (owner, 15 Dec 2026): the last section pill, Setup, moved to the Setup menu, so the pill row is gone.
    assert.doesNotMatch(page, /chooseSection/);
    assert.match(page, /<InventoryHubTabs hub="setup" current="add" \/>/);
    assert.doesNotMatch(page, /value: 'receive'/);
    // Menu 2 (15 Dec 2026): Transfers moved to Stock movement > Transfer stock.
    assert.doesNotMatch(page, /value: 'transfers'/);
    assert.match(
        page,
        /const section = computed\(\(\) => \(onSetup\.value \? 'setup' : 'list'\)\);/,
    );
    // An old "#store-request" link to this page opens the request on Transfer stock.
    assert.match(page, /openingHash === '#store-request'/);
    assert.match(
        page,
        /router\.visit\(`\/inventory\/transfers\$\{openingHash\}`/,
    );
});

// STK-66b (owner, 15 Dec 2026): one Live stock row per medicine; the name truncates with the full item name on hover.
test('the stock list rows keep long words on one line with the full text on hover', () => {
    const live = read('resources/js/components/inventory/LiveStockTable.vue');
    assert.match(page, /<LiveStockTable/);
    assert.match(
        live,
        /class="block truncate font-medium"\s+:title="group\.itemName"/,
    );
    assert.match(live, /min-w-\[14rem\]/);
    assert.doesNotMatch(page, /<aside/);
    assert.doesNotMatch(page, /Not mapped to Medicine/);
});
