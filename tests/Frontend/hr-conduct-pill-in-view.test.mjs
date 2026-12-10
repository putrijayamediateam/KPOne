import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Owner, 9 Dec 2026: on a phone the Conduct section pills scroll sideways, and a page that opens on a later pill
// (Closed, say) shows that pill instead of leaving it off the right edge.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const composable = read('resources/js/composables/hr/useChosenPillInView.ts');

test('the chosen pill is scrolled into view inside its own row only', () => {
    assert.match(composable, /\[role="tab"\]\[aria-selected="true"\]/);
    assert.match(composable, /row\.scrollWidth > row\.clientWidth/);
    assert.match(composable, /row\.scrollLeft =/);
    assert.doesNotMatch(composable, /scrollIntoView|window\.scroll/);
});

for (const page of ['Incidents', 'Discipline', 'Appraisals']) {
    test(`${page}: the pill row scrolls on a phone and keeps the chosen pill in view`, () => {
        const source = read(`resources/js/pages/HR/${page}.vue`);
        assert.match(source, /useChosenPillInView\(\)/);
        assert.match(
            source,
            /ref="pillRow"\s+role="tablist"[\s\S]{0,200}overflow-x-auto[\s\S]{0,80}sm:flex-wrap/,
        );
    });
}
