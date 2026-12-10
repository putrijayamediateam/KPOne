import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/StockHealth.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('Stock health shows a Fast moving or Slow moving chip with a dot and words, and none for normal', () => {
    assert.match(flat, /row\.movement === 'fast'/);
    assert.match(flat, /row\.movement === 'slow'/);
    // Page 45 (owner pick B, 9 Dec 2026, assertion change approved): the chip names the branch, since it is worked out
    // for the whole branch while each row is one place.
    assert.match(flat, />Fast at \{\{ health\.branchName \}\}<\/span/);
    assert.match(flat, />Slow at \{\{ health\.branchName \}\}<\/span/);
    // Colour is never the only signal: each chip has a dot and the words.
    assert.equal((page.match(/data-testid="movement-chip"/g) ?? []).length, 2);
    assert.ok(
        (page.match(/size-1\.5 rounded-full bg-current/g) ?? []).length >= 2,
    );
    assert.doesNotMatch(flat, /Normal<\/span/);
});

test('Stock health filters All, Fast moving and Slow moving through the server and explains the basis', () => {
    assert.match(flat, /\{ value: null, label: 'All' \}/);
    assert.match(flat, /\{ value: 'fast', label: 'Fast moving' \}/);
    assert.match(flat, /\{ value: 'slow', label: 'Slow moving' \}/);
    assert.match(flat, /move: move\.value \?\? undefined/);
    assert.match(
        flat,
        /Based on how often it was dispensed at this branch in the last \{\{ health\.movementDays \?\? 90 \}\} days, whichever period you choose\./,
    );
    // Read only: no write call and no cost on this page.
    assert.doesNotMatch(page, /router\.(post|put|patch|delete)/);
});
