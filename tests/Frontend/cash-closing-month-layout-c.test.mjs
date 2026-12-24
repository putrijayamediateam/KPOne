import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Layout C for the monthly cash closing (owner, 8 Dec 2026).
const month = readFileSync(
    new URL(
        '../../resources/js/pages/Billing/CashClosingMonth.vue',
        import.meta.url,
    ),
    'utf8',
);
const startDate = readFileSync(
    new URL(
        '../../resources/js/components/billing/CashClosingStartDate.vue',
        import.meta.url,
    ),
    'utf8',
);

test('the month switcher, money and day counts share one blue card', () => {
    const hero = month.slice(
        month.indexOf('data-testid="month-hero"'),
        month.indexOf('<CashClosingStartDate'),
    );
    assert.match(month, /linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);

    for (const id of [
        'month-nav',
        'summary-counted',
        'summary-difference',
        "id: 'summary-waiting'",
        "id: 'summary-not-counted'",
    ]) {
        assert.ok(hero.includes(id), id);
    }

    // No outlined boxes left on the page.
    assert.doesNotMatch(month, /rounded-xl border bg-card/);
    assert.doesNotMatch(month, /OperationalTable/);
});

test('one line per day with a details toggle, and no helpful info', () => {
    assert.match(month, /data-testid="month-list"/);
    assert.match(month, /:aria-expanded="isOpen\(entry\.row\.date\)"/);
    assert.match(month, /v-if="isOpen\(entry\.row\.date\)"/);
    assert.match(month, /@click\.stop\s/);
    // No helpful info card (owner, 22 Dec 2026; Billing and Panel build, page 4).
    assert.doesNotMatch(month, /<HelpfulInfo/);
    assert.match(month, /rounded-2xl bg-card px-5 py-2 shadow-card/);
});

test('the start date is one quiet line, not an outlined card', () => {
    assert.doesNotMatch(startDate, /rounded-xl border bg-card/);
    assert.match(startDate, /flex flex-wrap items-center/);
});

test('days are newest first and the days before the start fold into one line', () => {
    const body = month.match(
        /const entries = computed\(\(\) =>\s*([\s\S]*?)\n\);/,
    )[1];
    // Drop the TypeScript type argument so the body runs as plain JavaScript.
    const entriesOf = new Function(
        'view',
        `return ${body.replace('reduce<Entry[]>', 'reduce').replace(/,\s*$/, '')};`,
    );
    const rows = ['01', '02', '03', '04'].map((day, index) => ({
        date: `2026-12-${day}`,
        status: index < 3 ? 'before_start' : 'waiting',
    }));
    const entries = entriesOf({ value: { rows } });
    assert.deepEqual(
        entries.map((entry) =>
            entry.kind === 'day'
                ? entry.row.date
                : `${entry.first}..${entry.last}`,
        ),
        ['2026-12-04', '2026-12-01..2026-12-03'],
    );
});
