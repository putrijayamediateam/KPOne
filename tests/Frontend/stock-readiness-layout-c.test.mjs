import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/Readiness.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

// Owner, 28 Dec 2026: the Stock list look.
test('tiles, one search box and pills choose the list, and the choice stays after saving', () => {
    assert.match(page, /<InventoryTiles :tiles="tiles"/);
    assert.match(flat, /<InventoryPills v-model="view" :pills="viewTabs"/);
    assert.equal((page.match(/type="search"/g) ?? []).length, 1);

    for (const v of ['skus', 'openings', 'barcodes']) {
        assert.match(page, new RegExp(`v-show="view === '${v}'"`));
    }

    // Openings waiting for a second person come first.
    assert.match(flat, /counts\.value\.openings > 0 \? 'openings'/);
    assert.equal((page.match(/view: view\.value/g) ?? []).length, 2);
    assert.equal((page.match(/preserveState: true/g) ?? []).length, 2);
    assert.match(flat, /href="\/inventory\/opening-import" variant="default"/);
});

test('no side panel, no blue card and no About box', () => {
    assert.doesNotMatch(page, /<aside/);
    assert.doesNotMatch(page, /aboutOpen|About this page|linear-gradient/);
});

test('table rows, one button a row, and pagers only past one page', () => {
    assert.match(page, /data-testid="readiness-sku-line"/);
    assert.match(page, /data-testid="readiness-opening-line"/);
    assert.match(page, /v-if="readiness\.lastPage > 1"/);
    assert.match(page, /v-if="readiness\.openingLastPage > 1"/);
    assert.match(flat, /:title="dispensingNote"/);
});
