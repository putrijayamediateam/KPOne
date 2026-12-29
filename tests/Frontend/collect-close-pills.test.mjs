// Owner, 8 Dec 2026 (page 39, "Instant pills"): the four collect-and-close pages read as one page: one sliding
// pill group that loads each page on hover, and (on the pages done so far) one shared header.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const tabs = read('resources/js/components/billing/CollectCloseTabs.vue');

test('the tabs are one sliding pill group that remembers its place across the pages', () => {
    assert.match(tabs, /<SlidingPill remember="collect-close" \/>/);
    assert.match(tabs, /rounded-full bg-muted p-\[3px\]/);
    assert.match(
        tabs,
        /:aria-current="tab\.key === current \? 'page' : undefined"/,
    );
    assert.doesNotMatch(tabs, /border-b-2|border-accent-blue/);
});

test('each pill loads its page on hover, and still shows only to people who may open it', () => {
    assert.match(tabs, /:href="tab\.href"\s+prefetch/);
    assert.match(tabs, /\.filter\(\(tab\) => tab\.show\)/);
    assert.match(tabs, /show: has\('payments\.reconcile\.branch'\)/);
});

test('Bills to collect and End of day are Billing pills, titled Billing', () => {
    // Billing and Panel build, pages 3 and 4: Bills to collect and End of day (daily and monthly) are Billing pills.
    for (const path of [
        'resources/js/pages/Billing/CashClosingMonth.vue',
        'resources/js/pages/Billing/CashClosings.vue',
    ]) {
        assert.match(read(path), /<PageHeader\s+title="Billing"/, path);
    }
});

test('on a phone the bar scrolls the chosen pill into view when the page opens', () => {
    assert.match(
        tabs,
        /querySelector<HTMLElement>\(\s*'\[aria-current="page"\]',?\s*\)/,
    );
    assert.match(
        tabs,
        /nav\.value\.scrollLeft =\s*chosen\.offsetLeft -\s*\(nav\.value\.clientWidth - chosen\.offsetWidth\) \/ 2;/,
    );
});

test('the bar has the same width on every page: no count and no bold on the chosen pill', () => {
    assert.doesNotMatch(tabs, /billsCount|font-semibold/);
});
