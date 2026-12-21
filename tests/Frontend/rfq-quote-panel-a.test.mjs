import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Side-panel review panel 1 (owner pick A, 9 Dec 2026): the quote panel follows the Open shifts panel.
const page = readFileSync(
    new URL('../../resources/js/pages/Inventory/RfqRound.vue', import.meta.url),
    'utf8',
);
const sheet = page.slice(
    page.indexOf('data-testid="rfq-quote-sheet"'),
    page.indexOf('</Dialog>', page.indexOf('data-testid="rfq-quote-sheet"')),
);

test('the quote panel opens with a blue live preview worked out on screen', () => {
    assert.match(sheet, /data-testid="rfq-quote-preview"/);
    assert.match(sheet, /aria-live="polite"/);
    assert.match(sheet, /bg-\[linear-gradient\(135deg,#0a84ff/);
    assert.match(page, /const quotePreview = computed\(/);
    assert.match(page, /never sent/);
});

test("each line is a soft group with a Supplying / Can't supply pill, terms in their own group", () => {
    assert.match(
        sheet,
        /rounded-\[18px\] bg-muted\/50[^"]*"\s+data-testid="rfq-quote-line"/,
    );
    assert.match(sheet, /<SlidingPill \/>[\s\S]{0,1400}>Supplying</);
    assert.match(sheet, /:aria-pressed="quote\.lines\[line\.id\]\.cannot"/);
    assert.match(sheet, />Terms</);
    assert.doesNotMatch(sheet, /<Checkbox/);
});

test('Save quote sits in a sticky footer beside Cancel', () => {
    assert.match(
        sheet,
        /sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background[\s\S]{0,400}min-h-11 flex-1"[\s\S]{0,120}>Cancel<[\s\S]{0,300}form="rfq-quote-form"\s+class="min-h-11 flex-\[2\]"/,
    );
});
