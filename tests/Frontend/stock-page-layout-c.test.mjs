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

// Slice 2 (owner, 18 Dec 2026, the prototype's tabs): the pages of a main tab keep the Collect and close pills.
test('the hub tabs copy the Collect and close pills and never scroll up inside the bar', () => {
    assert.match(
        tabs,
        /<SlidingPill :remember="`inventory-\$\{activeGroup\?\.key\}`" \/>/,
    );
    assert.match(tabs, /:href="item\.href"\s+prefetch/);
    assert.match(
        tabs,
        /:aria-current="item\.key === place\.page \? 'page' : undefined"/,
    );
    // A wheel or finger over the bar once scrolled its links out of sight (the pill is taller than the bar).
    assert.match(tabs, /overflow-x-auto overflow-y-hidden rounded-full/);
    // Owner, 21 Dec 2026 (card A): only the Reports pills copy the prototype's bold labels; the main tabs stay as they were.
    const from = tabs.lastIndexOf(
        '<nav',
        tabs.indexOf('inventory-report-tabs'),
    );
    const to = tabs.indexOf('</nav>', tabs.indexOf('inventory-report-pills'));
    assert.doesNotMatch(tabs.slice(0, from) + tabs.slice(to), /font-semibold/);
});

// STK-66b (owner, 15 Dec 2026): the side menu links the hubs, so the header's other-hub links are gone.
test('five main Inventory tabs, and no other-hub links in the page header', () => {
    // Slice 2 (owner, 18 Dec 2026): Stock, Purchasing, Central store, Counts and Setup, as in the prototype.
    for (const key of ['stock', 'purchasing', 'central', 'counts', 'setup']) {
        assert.match(hubs, new RegExp(`key: '${key}',\\s+label: '`));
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
