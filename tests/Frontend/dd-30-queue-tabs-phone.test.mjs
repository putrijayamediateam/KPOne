import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// DD-30: the Queue board tab strip fits a phone (Yasmin's option A, Daniel's look).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Queue/Index.vue');

test("on phones the branch board and the doctor's queue use the same status pills, with 44 px tabs", () => {
    // Redesign round 2 (owner, 9 Dec 2026, layout C): both views take the Registration board's segmented status pills.
    // Clinic operation (owner, 19 Dec 2026): one board for both views, so one strip.
    // Rebuild page 8 (owner, 22 Dec 2026): the strip is the Registration board's own status pills (they wrap, so no
    // sideways scroll on a phone).
    const strips = page.match(
        /ref="tabStrip"\s*role="tablist"[^>]*data-testid="queue-tab-strip"/g,
    );
    assert.equal(strips?.length, 1);
    assert.match(
        page,
        /data-testid="queue-tab-strip"[\s\S]{0,40}<button[\s\S]{0,400}rounded-full px-\[11px\] py-1\.5 text-\[13px\] font-semibold/,
    );

    const tabs = read('resources/js/components/ui/tabs/OperationalTabs.vue');
    assert.match(tabs, /max-lg:h-11/);
});

test('a chosen tab that is partly hidden scrolls fully into view, sideways only', () => {
    assert.match(
        page,
        /const selectOperationalTab = \(value: string\) => \{\s*selectTab\(value as QueueTab\);\s*void revealSelectedTab\(\)\.then\(updateTabFade\);/,
    );
    assert.match(
        page,
        /querySelector<HTMLElement>\('\[aria-selected="true"\]'\)/,
    );
    assert.match(page, /nav\.scrollLeft -= navBox\.left - tabBox\.left/);
    assert.match(page, /nav\.scrollLeft \+= tabBox\.right - navBox\.right/);
    assert.doesNotMatch(page, /scrollIntoView/);
});

test('the strip fades at its right edge only while more tabs are hidden to the right', () => {
    assert.match(
        page,
        /nav\.scrollWidth > nav\.clientWidth \+ 1 &&\s*nav\.scrollLeft \+ nav\.clientWidth < nav\.scrollWidth - 1/,
    );
    assert.match(
        page,
        /addEventListener\('scroll', updateTabFade, \{ passive: true \}\)/,
    );
    assert.match(page, /removeEventListener\('scroll', updateTabFade\)/);
});

test('the shared tab component is not changed by DD-30', () => {
    const tabs = read('resources/js/components/ui/tabs/OperationalTabs.vue');

    assert.match(tabs, /class="relative flex h-9 shrink-0/);
    assert.match(tabs, /:aria-selected="modelValue === tab\.value"/);
});
