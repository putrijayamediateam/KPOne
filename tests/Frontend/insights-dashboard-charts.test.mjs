import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review (owner pick, 9 Dec 2026): the Insights pages became a dashboard with the chart types the owner kept.
// The charts only draw the server's figures; nothing is recalculated.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const today = read('resources/js/pages/Insights/Today.vue');
const overview = read('resources/js/pages/Insights/Overview.vue');
const report = read('resources/js/pages/Insights/Report.vue');
const chart = (name) =>
    read(`resources/js/components/insights/charts/${name}.vue`);

test('the three Insights pages share link tabs that slide between pages', () => {
    for (const page of [today, overview, report]) {
        assert.match(page, /<SlidingPill remember="insights" \/>/);
        assert.match(page, /<Link\s+v-for="item in sections"/);
        assert.match(page, /\bprefetch\b/);
        assert.doesNotMatch(page, /<a\s+v-for="item in sections"/);
    }
});

test('Today: tiles switch the hourly chart, with a donut and ranking bars', () => {
    assert.match(today, /<SparkTile/);
    assert.match(today, /@select="tile\.key && \(metric = tile\.key\)"/);
    assert.match(today, /<AreaLineChart/);
    assert.match(today, /<DonutChart/);
    assert.match(today, /<RankingBars/);
    // The tiles show the server's own figures against yesterday's.
    assert.match(today, /sales\.previousTotalSen/);
    assert.match(today, /time\.previousAverage/);
});

test('Overview: a gauge per branch target and the branch radar, still with no red or green', () => {
    assert.match(overview, /<GaugeRing/);
    assert.match(overview, /<RadarChart/);
    assert.match(overview, /v-if="overview\.branches\.length > 1"/);
    assert.match(overview, /Math\.min\(100, row\.target\.percent \?\? 0\)/);
});

test('Report tabs: columns or calendar for each day, stacked receipts, donuts and bars', () => {
    assert.match(report, /<ColumnChart/);
    assert.match(report, /<CalendarHeatmap/);
    assert.match(report, /dailyView === 'calendar'/);
    assert.match(report, /<StackedColumnChart/);
    assert.match(report, /<DonutChart/);
    assert.match(report, /<RankingBars/);
    assert.match(report, /data-testid="insights-picked-day"/);
    // Owner, 9 Dec 2026: the age and gender pyramid reads the server's age-by-sex counts.
    assert.match(report, /<AgePyramid :bands="report\.ageByGender" \/>/);
    assert.match(
        read('resources/js/types/insights.ts'),
        /ageByGender: Record<string, Record<string, number>>;/,
    );
});

test('the charts use the blue family only and keep the fixed OTC row last', () => {
    for (const name of [
        'AgePyramid',
        'AreaLineChart',
        'CalendarHeatmap',
        'ColumnChart',
        'DonutChart',
        'GaugeRing',
        'RadarChart',
        'RankingBars',
        'SparkTile',
        'StackedColumnChart',
    ]) {
        assert.doesNotMatch(chart(name), /#e0457f|pink|brand/, name);
    }

    const bars = chart('RankingBars');
    assert.ok(bars.includes('.filter((item) => !item.fixed)'));
    assert.ok(bars.includes('...props.items.filter((item) => item.fixed),'));
    // The calendar starts its weeks on Monday, like the date picker.
    assert.match(chart('CalendarHeatmap'), /\(first\.getDay\(\) \+ 6\) % 7/);
});

test('row links (owner, 9 Dec 2026): Overview target rows and Price check rows open from anywhere in the row; the name stays a link', () => {
    const flat = (source) => source.replace(/\s+/g, ' ');
    const check = flat(read('resources/js/pages/Pricing/PriceCheck.vue'));
    const overviewFlat = flat(overview);

    for (const source of [check, overviewFlat]) {
        assert.match(
            source,
            /import \{ openRow \} from '@\/composables\/useRowLink';/,
        );
    }

    assert.equal(
        (
            check.match(
                /@click=" openRow\( \$event, row\.chargePublicId \? historyHref\(row\) : null, \) "/g,
            ) ?? []
        ).length,
        2,
    );
    assert.equal((check.match(/data-testid="history-link"/g) ?? []).length, 2);
    assert.match(
        overviewFlat,
        /openRow\( \$event, overview\.canSetTargets \? '\/sales-targets' : null, \)/,
    );
    assert.match(
        overviewFlat,
        /<a v-if="overview\.canSetTargets" href="\/sales-targets"[^>]*>\{\{ row\.branch \}\}<\/a/,
    );
});
