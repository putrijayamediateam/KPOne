import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const hubs = read('resources/js/lib/inventory-hubs.ts');

// Option B (owner, 15 Dec 2026): the Catalogue hub's tabs sat in Setup. Slice 2 (owner, 18 Dec 2026, the prototype's
// side panel): Setup keeps the supplier and opening-stock pages, and the catalogue pages are the Product & service menu.
const keysBetween = (from, to) =>
    [
        ...hubs
            .slice(hubs.indexOf(from), hubs.indexOf(to))
            .matchAll(/key: '([^']+)'/g),
    ].map((m) => m[1]);

test('Setup holds the supplier and opening-stock pages, Product & service the catalogue, and there is no Catalogue hub', () => {
    assert.deepEqual(keysBetween("key: 'setup',", '    product: {'), [
        'setup',
        'suppliers',
        'terms',
        // Owner, 19 Dec 2026 (card, recommended): the prototype's four Setup pages.
        'setup-packages',
        'opening',
    ]);
    assert.deepEqual(keysBetween('    product: {', '    reports: {'), [
        'product',
        'medicine',
        'service',
        'packages',
        'skus',
        'options',
    ]);
    assert.doesNotMatch(hubs, /\bcatalogue: \{/);
});
