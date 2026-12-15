import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Owner, 9 Dec 2026 (page review 53, layout C): the SKUs page sits in the Catalogue hub, with a blue hero holding the
// Active/Inactive/All tiles and the search, one line per SKU at 1366 and the edit form opening under its row.
const page = readFileSync(
    new URL('../../resources/js/pages/Inventory/Skus.vue', import.meta.url),
    'utf8',
);

// STK-66 (owner pick A, 15 Dec 2026): SKUs is the Stock hub's Masterlist tab.
test('the SKUs page uses the Stock hub header and tab row, with no back link', () => {
    assert.match(page, /title="Stock"/);
    assert.match(page, /<InventoryHubLinks current="stock" \/>/);
    assert.match(page, /<InventoryHubTabs hub="stock" current="skus" \/>/);
    assert.doesNotMatch(page, /BackLink/);
});

test('the hero holds the status tiles, the count badge on the chosen tile, the search pill and About', () => {
    assert.match(page, /data-testid="skus-hero"/);
    assert.match(page, /role="radiogroup"[\s\S]*data-testid="sku-status-tabs"/);
    assert.match(page, /'bg-card ring-2 ring-primary\/60'/);
    assert.match(
        page,
        /v-if="status === option\.value"\s+class="rounded-full bg-primary[^"]*text-primary-foreground/,
    );
    assert.match(page, /\{\{ skus\.total \}\}/);
    assert.match(page, /class="h-11 rounded-full bg-card pl-10 lg:h-9"/);
    assert.match(page, /aria-controls="skus-about"/);
    assert.doesNotMatch(page, /SlidingPill/);
});

test('one line per SKU from lg, the edit form opens under its row, and the old pick list is gone', () => {
    assert.match(page, /const skuColumns =\s+'lg:grid-cols-\[130px_/);
    assert.match(page, /:class="skuColumns"/);
    assert.match(
        page,
        /<SlideToggle>\s*<div v-if="editing === sku\.publicId">\s*<form\s+class="grid gap-4 border-t bg-muted\/40[^"]*lg:grid-cols-2"/,
    );
    assert.doesNotMatch(page, /aria-label="Pick a SKU"|chosenSku/);
    assert.match(page, /v-if="skus\.lastPage > 1"/);
});

// Owner, 9 Dec 2026 (page review 53): a click anywhere on a SKU row opens its edit form, through the shared row-link checks.
test('a SKU row opens its edit form from anywhere; a row being edited ignores the click', () => {
    const page = readFileSync(
        new URL('../../resources/js/pages/Inventory/Skus.vue', import.meta.url),
        'utf8',
    );
    assert.match(
        page,
        /import \{ openRow \} from '@\/composables\/useRowLink';/,
    );
    assert.match(page, /@click="openEdit\(\$event, sku\)"/);
    assert.match(
        page,
        /!props\.skus\.canManage \|\| editing\.value === sku\.publicId/,
    );
    assert.match(page, /openRow\(event, \(\) => startEdit\(sku\)\)/);
    assert.match(page, /:aria-label="`Edit \$\{sku\.skuCode\}`"/);
});

// Owner, 9 Dec 2026 ("option 2"): the SKU row open for editing is the chosen row: row-chosen and a semibold name.
test('the SKU row being edited uses the shared chosen-row look', () => {
    const page = readFileSync(
        new URL('../../resources/js/pages/Inventory/Skus.vue', import.meta.url),
        'utf8',
    );
    assert.match(page, /editing === sku\.publicId\s*\?\s*'row-chosen'/);
    assert.match(page, /editing === sku\.publicId\s*\?\s*'lg:font-semibold'/);
});
