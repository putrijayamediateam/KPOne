// Page review 31 (owner, 8 Dec 2026, "Build C"): Returns to check is a list on the left and the chosen return in a
// blue card on the right, with one Open case button; still read only.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Dispensary/ReturnsToCheck.vue',
        import.meta.url,
    ),
    'utf8',
);

test('the tabs and the medicine filter share one row, with the sliding pill', () => {
    assert.match(
        page,
        /lg:flex-row lg:items-center lg:justify-between"\s+data-testid="returns-toolbar"/,
    );
    assert.match(page, /<SlidingPill \/>/);
    assert.doesNotMatch(page, /rounded-xl border bg-card p-3 shadow-card/);
});

test('picking a row only selects it; the first row is chosen by default and reset on a new page', () => {
    assert.match(page, /props\.returns\.rows\[0\] \?\?/);
    assert.match(
        page,
        /watch\(\s*\(\) => props\.returns\.rows,\s*\(\) => \(selectedId\.value = null\),?\s*\)/,
    );
    assert.match(page, /@click="pick\(row\)"/);
    assert.match(
        page,
        /:aria-pressed="selected\?\.publicId === row\.publicId"/,
    );
});

test('the chosen return is a blue card with a primary button only when this person can check it', () => {
    assert.match(page, /data-testid="selected-return"/);
    assert.match(page, /bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);
    assert.match(
        page,
        /checked \|\| selected\.recordedByMe \? 'outline' : 'default'/,
    );
    assert.match(page, /v-if="selected\.recordedByMe && !checked"/);
});

test('your own waiting return carries a Yours chip and outcome chips have no outline', () => {
    assert.match(page, /v-if="row\.recordedByMe"[\s\S]{0,200}>Yours</);
    assert.match(
        page,
        /\? 'bg-info-wash text-info'\s+: 'bg-muted text-foreground'/,
    );
});
