// Page review 70 (owner pick C, 9 Dec 2026): Treatment usage gets the blue hero with view tiles, one search box,
// one line per row, the rules behind About this page, and a stock row that opens Record use or waste.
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

test('the hero holds the view tiles, today, one search box, About and the scanner', () => {
    assert.match(page, /<PageHeader\s+class="text-base"/);
    assert.match(page, /data-testid="usage-hero"/);
    assert.match(page, /data-testid="usage-today"/);
    assert.match(page, /v-model="searchText"/);
    assert.match(page, /aria-controls="usage-about"/);
    assert.match(page, /view: view\.value,/);
    assert.equal((page.match(/type="search"/g) ?? []).length, 1);
});

test('stock and entries are one line per row with static column classes and compact pagers', () => {
    assert.match(page, /const stockColumns =\s+'lg:grid-cols-\[/);
    assert.match(page, /const entryColumns =\s+'lg:grid-cols-\[/);
    assert.doesNotMatch(page, /grid-cols-\[[^\]']*\$\{/);
    assert.equal((page.match(/<CompactPagination/g) ?? []).length, 2);
    assert.match(page, /trimQuantity\(row\.quantity\)/);
    assert.doesNotMatch(page, />\s*Previous\s*</);
});

test('a usable stock row opens Record use or waste from anywhere; an unusable one does nothing', () => {
    assert.match(page, /@click="openStock\(\$event, row\)"/);
    assert.match(
        page,
        /if \(!row\.usable\) \{\s*return;\s*\}\s*openRow\(event, \(\) => showRecord\(row\)\)/,
    );
    assert.match(
        page,
        /row\.usable \? 'cursor-pointer hover:bg-muted\/40' : ''/,
    );
});
