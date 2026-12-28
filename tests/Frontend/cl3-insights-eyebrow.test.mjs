import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) => readFileSync(p, 'utf8');
const today = read('resources/js/pages/Insights/Today.vue');
const overview = read('resources/js/pages/Insights/Overview.vue');

test('the eyebrow prints just "Insights" when there is no date or month, and is sentence case', () => {
    assert.match(today, /date === '—' \? 'Insights' : `Insights · \$\{date\}`/);
    assert.match(
        overview,
        /Number\.isNaN\(date\.getTime\(\)\)\s*\? 'Insights'/,
    );
    assert.doesNotMatch(today, /text-muted-foreground uppercase/);
    assert.doesNotMatch(overview, /text-muted-foreground uppercase/);
});

test('the report tabs scroll with the shared edge fade on Today and Overview, as on the other report pages', () => {
    // Reports idea 1 (owner, 28 Dec 2026): every Insights page uses the one InsightsTabs.
    const tabs = read('resources/js/components/insights/InsightsTabs.vue');

    for (const page of [today, overview]) {
        assert.match(page, /<InsightsTabs \/>/);
    }

    assert.match(tabs, /useScrollStrip\(strip, '\[aria-current="page"\]'\)/);
    assert.match(tabs, /:style="fadeStyle"/);
    assert.match(tabs, /@scroll\.passive="measure"/);
    assert.match(tabs, /:aria-current="tab\.current \? 'page' : undefined"/);
});
