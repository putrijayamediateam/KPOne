import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// DD-30: the Queue board tab strip fits a phone (Yasmin's option A, Daniel's look).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Queue/Index.vue');

test("on phones the branch board uses the same underline strip as the doctor's queue, with 44 px tabs", () => {
    // Owner, 3 Dec 2026: the branch board takes the demo MyQueue look; both scopes render this strip.
    const strips = page.match(
        /ref="tabStrip"\s*class="-mt-1 min-w-0"\s*data-testid="queue-tab-strip"\s*>\s*<OperationalTabs\s*:model-value="activeTab"\s*variant="underline"/g,
    );
    assert.equal(strips?.length, 2);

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
