import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/ReorderSuggestions.vue',
        import.meta.url,
    ),
    'utf8',
);

// Page 48 (owner pick C, 8 Dec 2026).
test('Reorder suggestions is the Reorder tab of the Purchasing hub', () => {
    assert.match(page, /<PageHeader title="Purchasing"/);
    assert.match(page, /<InventoryHubLinks current="purchasing" \/>/);
    assert.match(
        page,
        /<InventoryHubTabs hub="purchasing" current="reorder" \/>/,
    );
    assert.doesNotMatch(page, /BackLink/);
});

test('the blue card holds the counts and Request these', () => {
    assert.match(
        page,
        /data-testid="reorder-hero"[\s\S]*?data-testid="reorder-strip"[\s\S]*?data-testid="reorder-request-these"/,
    );
    assert.match(page, /rgba\(0,122,255,0\.16\)/);
});

test('the method sits behind a toggle and rows stay one line at 1366', () => {
    assert.match(page, /:aria-expanded="methodOpen"/);
    assert.match(page, /v-show="methodOpen"/);
    // Page 48 (owner pick B, 9 Dec 2026, assertion change approved): one line a medicine instead of the column grid;
    // the whole row opens its details.
    assert.match(
        page,
        /data-testid="reorder-row"\s+@click="toggleRow\(row\.key\)"/,
    );
    assert.match(page, /data-testid="reorder-line"/);
    assert.match(page, /:aria-expanded="openRows\[row\.key\] === true"/);
    assert.match(page, /v-if="suggestions\.lastPage > 1"/);
});
