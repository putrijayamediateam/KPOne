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
    assert.match(page, /<PageHeader title="Inventory"/);
    assert.doesNotMatch(page, /<InventoryHubLinks/);
    assert.match(
        page,
        /<InventoryHubTabs hub="purchasing" current="reorder" \/>/,
    );
    assert.doesNotMatch(page, /BackLink/);
});

// UI parity (owner, 18 Dec 2026): the prototype's white Suggested order card holds the counts, the table and the buttons.
test('the Suggested order card holds the counts and the order buttons', () => {
    assert.match(
        page,
        /data-testid="reorder-hero"[\s\S]*?data-testid="reorder-strip"[\s\S]*?data-testid="reorder-request-these"/,
    );
    assert.match(page, /<h2 class="text-base font-bold">Suggested order<\/h2>/);
});

test('the method sits behind a toggle and rows stay one line at 1366', () => {
    assert.match(page, /:aria-expanded="methodOpen"/);
    assert.match(page, /v-show="methodOpen"/);
    // Page 48 (owner pick B, 9 Dec 2026, assertion change approved): one line a medicine instead of the column grid;
    // the whole row opens its details.
    // UI parity (owner, 18 Dec 2026): one table row a medicine, nothing hidden behind a chevron.
    assert.match(page, /data-testid="reorder-row"/);
    assert.match(page, /data-testid="reorder-line"/);
    assert.doesNotMatch(page, /openRows/);
    assert.match(page, /v-if="suggestions\.lastPage > 1"/);
});
