import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Side-panel review panel 2 (owner pick A, 9 Dec 2026): Enter / Replace cost follows the Open shifts panel.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/HandCosts.vue',
        import.meta.url,
    ),
    'utf8',
);
const start = page.indexOf('data-testid="hand-cost-sheet"');
const sheet = page.slice(start, page.indexOf('</Dialog>', start));

test('the cost panel opens with a blue preview of what goes for checking', () => {
    assert.match(sheet, /data-testid="hand-cost-preview"/);
    assert.match(sheet, /bg-\[linear-gradient\(135deg,#0a84ff/);
    assert.match(sheet, />Goes to a second person</);
    assert.match(sheet, /A second person must check this before it counts\./);
});

test('cost and reason sit in soft groups, reasons on the sliding pill, the shared note field', () => {
    assert.match(sheet, />Cost</);
    assert.match(sheet, />Why</);
    assert.equal(
        [...sheet.matchAll(/rounded-\[18px\] bg-muted\/50/g)].length,
        2,
    );
    assert.match(
        sheet,
        /data-testid="hand-cost-reasons"\s*>\s*<SlidingPill \/>/,
    );
    assert.match(sheet, /has-checked:bg-card/);
    assert.match(sheet, /<Textarea\s+id="hand-note"/);
    assert.doesNotMatch(sheet, /<textarea/);
});

test('Send for checking sits in a sticky footer and stays locked while sending', () => {
    assert.match(
        sheet,
        /sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background[\s\S]{0,500}min-h-11 flex-1"[\s\S]{0,200}>Cancel<[\s\S]{0,200}form="hand-cost-form"\s+class="min-h-11 flex-\[2\]"/,
    );
    assert.match(sheet, /if \(entry\.processing\) event\.preventDefault\(\);/);
    assert.match(
        sheet,
        /entry\.processing \? 'Sending…' : 'Send for checking'/,
    );
});
