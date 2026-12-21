import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Owner, 9 Dec 2026 (page review 54, layout C): Stock count and Write-off share a blue hero with view tiles, the
// search and the barcode box; the rules sit behind About this page; cases, counts due and targets are one line each.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/GovernedStock.vue',
        import.meta.url,
    ),
    'utf8',
);

test('the hero holds the view tiles, the search, the barcode box and About this page', () => {
    assert.match(page, /data-testid="governed-hero"/);
    assert.match(page, /v-for="tile in tiles"/);
    assert.match(page, /:aria-pressed="view === tile\.view"/);
    // Owner, 21 Dec 2026 ("redesign bagi nampak kemas"): the view tiles became one pill row.
    assert.match(page, /'bg-card font-semibold shadow-card'/);
    assert.match(page, /aria-controls="governed-about"/);
    assert.match(page, /id="governed-about"/);
    assert.match(page, /<ScanInput\s+context="search"/);
    assert.match(page, /view: view\.value,/);
});

test('cases, counts due and targets are views with one-line rows from lg', () => {
    assert.match(page, /v-show="view === 'cases'"/);
    assert.match(page, /v-show="view === 'due'"/);
    assert.match(page, /v-show="view === 'targets'"/);

    for (const name of [
        'countColumns',
        'writeoffColumns',
        'dueColumns',
        'targetColumns',
    ]) {
        assert.match(page, new RegExp(`:class="${name}"`), name);
    }

    // Full class names only, so Tailwind finds every column layout.
    assert.doesNotMatch(page, /grid-cols-\[[^\]']*\$\{/);
    assert.match(page, /data-testid="count-difference"/);
});

test('the old three-column grid, the side rail and the rounder write-off cards are gone', () => {
    assert.doesNotMatch(page, /hasDueColumn|aria-label="Stock controls"/);
    assert.doesNotMatch(page, /data-\[mode=writeoff\]:\[&_\.rounded-xl\]/);
    assert.match(page, /<PageHeader\s+class="text-base"/);
});

test('a case row opens its evidence history from anywhere; the clock button stays for keyboard users', () => {
    assert.match(
        page,
        /class="cursor-pointer px-4 py-3 hover:bg-muted\/40 lg:py-2\.5"\s+@click="openHistory\(\$event, row\)"/,
    );
    assert.match(page, /openRow\(event, \(\) => \(history\.value = row\)\)/);
    assert.match(page, /<History\s+class="size-4"\s+aria-hidden="true"\s*\/>/);
    assert.doesNotMatch(page, />\s*Evidence history\s*<\/button>/);
});
