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
    for (const page of [today, overview]) {
        assert.match(
            page,
            /useScrollStrip\(reportTabs, '\[aria-current="page"\]'\)/,
        );
        assert.match(page, /:style="reportTabsFade"/);
        assert.match(page, /@scroll\.passive="measureReportTabs"/);
    }

    assert.match(
        today,
        /:aria-current="item\.id === 'today' \? 'page' : undefined"/,
    );
});
