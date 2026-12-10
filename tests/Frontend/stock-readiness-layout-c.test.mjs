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

// Page 51 (owner pick C, 9 Dec 2026).
test('the blue card has the check pills that choose the list, and the choice stays after saving', () => {
    assert.match(page, /data-testid="readiness-hero"/);
    // Page 51 (owner pick B, 9 Dec 2026, assertion change approved): pill tabs with counts choose the list.
    assert.match(flat, /<OperationalTabs v-model="view" :tabs="viewTabs"/);
    assert.match(flat, /variant="pill"/);

    for (const v of ['skus', 'openings', 'barcodes']) {
        assert.match(page, new RegExp(`v-show="view === '${v}'"`));
    }

    // Openings waiting for a second person come first.
    assert.match(flat, /counts\.value\.openings > 0 \? 'openings'/);
    assert.equal((page.match(/view: view\.value/g) ?? []).length, 2);
    assert.equal((page.match(/preserveState: true/g) ?? []).length, 2);
    assert.match(flat, /href="\/inventory\/opening-import" variant="default"/);
});

test('no side panel; the notes sit behind About this page', () => {
    assert.doesNotMatch(page, /<aside/);
    assert.doesNotMatch(page, /lg:row-span-12/);
    assert.match(flat, /:aria-expanded="aboutOpen"/);
    assert.match(flat, /v-show="aboutOpen" id="readiness-about"/);
    assert.match(page, /class="h-11 rounded-full pl-10 lg:h-9"/);
});

test('one-line rows and pagers only past one page', () => {
    // Page 51 (owner pick B, 9 Dec 2026, assertion change approved): one line a row instead of column grids.
    assert.match(page, /data-testid="readiness-sku-line"/);
    assert.match(page, /data-testid="readiness-opening-line"/);
    assert.doesNotMatch(page, /skuColumns|openingColumns/);
    assert.doesNotMatch(page, /<dl/);
    assert.match(page, /v-if="readiness\.lastPage > 1"/);
    assert.match(page, /v-if="readiness\.openingLastPage > 1"/);
    assert.match(flat, /:title="dispensingNote"/);
});
