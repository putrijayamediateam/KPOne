import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

// Menu 7 (owner, 15 Dec 2026): Activity is the movements list on its own menu, with who made each movement.
test('Activity has its hub, a By column and the History link goes there', () => {
    const page = read('resources/js/pages/Inventory/Index.vue');
    assert.match(
        page,
        /<InventoryHubTabs hub="activity" current="history" \/>/,
    );
    assert.match(page, /<th scope="col">By<\/th>/);
    assert.match(
        page,
        /router\.get\('\/inventory\/activity', \{\s+search: group\.skuCode,/,
    );
    assert.match(
        read('resources/js/lib/inventory-hubs.ts'),
        // Slice 2 (owner, 18 Dec 2026): the prototype calls it Records, under Reports.
        /label: 'Records',\s+href: '\/inventory\/activity'/,
    );
});
