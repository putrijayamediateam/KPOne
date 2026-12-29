import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Inventory page 6 (owner pick B, 23 Dec 2026): a small quote pop-up, shared by the Quotations list and the round page.
// It replaces the side-panel look of 9 Dec (pick A).
const sheet = readFileSync(
    new URL(
        '../../resources/js/components/inventory/RfqQuoteDialog.vue',
        import.meta.url,
    ),
    'utf8',
);
const round = readFileSync(
    new URL('../../resources/js/pages/Inventory/RfqRound.vue', import.meta.url),
    'utf8',
);
const list = readFileSync(
    new URL('../../resources/js/pages/Inventory/Rfqs.vue', import.meta.url),
    'utf8',
);

test('the quote pop-up is one table row per item with a live total line', () => {
    assert.match(sheet, /data-testid="rfq-quote-sheet"/);
    assert.match(sheet, /data-testid="rfq-quote-line"/);
    assert.match(sheet, />\s*Units \/ pack\s*</);
    assert.match(sheet, /Can't supply/);
    assert.match(sheet, /data-testid="rfq-quote-preview"/);
    assert.match(sheet, /aria-live="polite"/);
    assert.match(sheet, /const quotePreview = computed\(/);
    assert.match(sheet, /never sent/);
});

test('Back and Save sit side by side', () => {
    assert.match(sheet, />Back</);
    assert.match(sheet, /data-testid="rfq-save-quote"\s+>Save</);
});

test('the list and the round page both use it; the list opens it over itself', () => {
    assert.match(round, /<RfqQuoteDialog/);
    assert.match(list, /<RfqQuoteDialog[\s\S]{0,400}from="list"/);
    assert.match(sheet, /from: props\.from \?\? null/);
});
