// Owner, 28 Dec 2026: Treatment room use in the Stock list look: tiles, one search box, pills, tables and one button a row.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/TreatmentUsage.vue',
        import.meta.url,
    ),
    'utf8',
);

test('today counts, one search box, pills and scanning in a pop-up; no About box', () => {
    assert.match(page, /data-testid="usage-today"/);
    assert.match(page, /v-model="searchText"/);
    assert.match(page, /<InventoryPills\s+v-model="view"/);
    assert.match(page, /@click="scanning = true"/);
    assert.match(page, /view: view\.value,/);
    assert.equal((page.match(/type="search"/g) ?? []).length, 1);
    assert.doesNotMatch(page, /aboutOpen|About this page|linear-gradient/);
});

test('stock and entries are tables with compact pagers', () => {
    assert.equal((page.match(/<table/g) ?? []).length, 2);
    assert.equal((page.match(/<CompactPagination/g) ?? []).length, 2);
    assert.match(page, /quantityWithUnit\(\s*row\.quantity,/);
    assert.doesNotMatch(page, />\s*Previous\s*</);
});

test('a usable stock row opens Record use or waste from anywhere; an unusable one does nothing', () => {
    assert.match(page, /@click="openStock\(\$event, row\)"/);
    assert.match(
        page,
        /if \(!row\.usable\) \{\s*return;\s*\}\s*openRow\(event, \(\) => showRecord\(row\)\)/,
    );
    assert.match(page, /row\.usable \? rowClick : ''/);
});
