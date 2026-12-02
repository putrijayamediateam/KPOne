import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// QA polish from the 1 Dec handover (Daniel's notes): look only.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('Insights ranking names wrap in full on a phone and clamp to two lines from sm up', () => {
    const report = read('resources/js/pages/Insights/Report.vue');

    assert.match(
        report,
        /<span\s+class="sm:line-clamp-2"\s+:title="row\.name"/,
    );
});

test('Insights Overview "Month so far" figures have room between the columns', () => {
    const overview = read('resources/js/pages/Insights/Overview.vue');
    const table = overview.slice(
        overview.indexOf('data-testid="overview-month-cards"'),
        overview.indexOf(
            '</table>',
            overview.indexOf('data-testid="overview-month-cards"'),
        ),
    );

    assert.equal((table.match(/py-2 pl-6 text-right/g) ?? []).length, 12);
});

test('daily close dots have a colour per state, with the word always beside them', () => {
    const overview = read('resources/js/pages/Insights/Overview.vue');

    for (const [state, tone] of [
        ['approved', 'bg-success'],
        ['open', 'bg-info'],
        ['waiting', 'bg-warning'],
        ['returned', 'bg-destructive'],
        ['not_counted', 'bg-destructive'],
    ]) {
        assert.match(overview, new RegExp(`${state}: '${tone}'`), state);
    }

    assert.match(overview, /closeLabels\[row\.yesterdayClose\]/);
});

test('Transfers line values share one right edge on a phone', () => {
    const panel = read(
        'resources/js/components/inventory/InventoryOperationsPanel.vue',
    );

    assert.equal(
        (
            panel.match(
                /@max-\[420px\]:py-0\.5 @max-\[420px\]:pr-0 @max-\[420px\]:text-left/g,
            ) ?? []
        ).length,
        2,
    );
});
