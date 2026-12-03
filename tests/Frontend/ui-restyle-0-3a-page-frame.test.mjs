import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const frame = read('resources/js/components/ui/page-frame/PageFrame.vue');
const bar = read('resources/js/components/ui/page-frame/StickyActionBar.vue');

test('0.3a: the page frame fills the screen at every width and keeps the GUIDE section 19 padding', () => {
    // Owner, 3 Dec 2026: every page is full width, as in the demo. The width prop is still accepted.
    assert.doesNotMatch(frame, /max-w-/);
    assert.match(frame, /width\?: 'narrow' \| 'default' \| 'work' \| 'wide'/);

    assert.match(frame, /px-4 py-6 lg:px-8/);
    assert.match(frame, /gap-6/);
});

test('0.3a: the activity strip renders only when a page passes the slot', () => {
    assert.match(frame, /v-if="\$slots\.activity"/);
});

test('0.3a: the sticky action bar has a solid full-width backdrop, a hairline and phone-sized buttons', () => {
    assert.match(bar, /sticky bottom-0/);
    assert.match(bar, /border-t bg-background /);
    assert.doesNotMatch(bar, /bg-background\//);
    assert.doesNotMatch(bar, /backdrop-blur/);
    assert.match(bar, /max-lg:\[&_button\]:min-h-11/);
    assert.match(bar, /env\(safe-area-inset-bottom\)/);
});

test('0.3a: the bar keeps its buttons in the same full-width frame as the page', () => {
    assert.doesNotMatch(bar, /max-w-/);
    assert.match(bar, /width\?: 'narrow' \| 'default' \| 'work' \| 'wide'/);

    assert.match(bar, /px-4 py-3/);
    assert.match(bar, /lg:px-8/);
});
