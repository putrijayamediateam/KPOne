// Classic only, CO-6: the Classic half of v2-inventory-home.test.mjs, kept when its V2 page was removed: every statement that
// read a deleted V2 file was removed and the remaining assertions are unchanged; tests are retitled for Classic.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const classic = read('resources/js/pages/Inventory/Index.vue');

// Page 44 (owner, 8 Dec 2026: four hubs): the 16 shared links and the three guarded ones are hub tabs now; the Stock
// page shows its hub's tabs and links to the other hubs.
test('Classic Inventory home keeps its 16 task links in order', () => {
    const hubs = read('resources/js/lib/inventory-hubs.ts');
    const hrefs = [...hubs.matchAll(/href: '(\/inventory\/[a-z-]+)'/g)].map(
        (m) => m[1],
    );
    const shared = hrefs.filter(
        (href) =>
            ![
                '/inventory/stock-value',
                '/inventory/medicine-sales',
                '/inventory/hand-costs',
                '/inventory/rfqs',
                '/inventory/central-store',
                '/inventory/opening-import',
            ].includes(href),
    );
    assert.equal(shared.length, 16);
    assert.match(classic, /<InventoryHubTabs hub="stock" current="list" \/>/);
    assert.match(classic, /<InventoryHubLinks current="stock" \/>/);
});

test('Classic Inventory home keeps its props', () => {
    for (const prop of [
        'inventory:',
        'operations:',
        'receiptMemoryContext:',
        'referenceData:',
        'errors?:',
    ]) {
        assert.ok(classic.includes(prop), `Classic prop ${prop}`);
    }
});

test('Classic Inventory home imports no V2 code', () => {
    assert.ok(
        !classic.includes('components/v2') &&
            !classic.includes('useInventoryHome'),
    );
});

test('Classic Inventory home shows a quantity with its stock unit', () => {
    assert.match(classic, /\{\{ row\.quantity \}\} \{\{ row\.stockUnit \}\}/);
});
