import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const month = read('resources/js/pages/Billing/CashClosingMonth.vue');
const daily = read('resources/js/pages/Billing/CashClosings.vue');

test('the month view is read only and links each day to the daily page', () => {
    assert.doesNotMatch(month, /router\.(post|put|patch|delete)|useForm/);
    assert.ok(month.includes('`/cash-closings?date=${row.date}`'));
    assert.ok(month.includes('`Open day, ${longDate(entry.row.date)}`'));
    // The phone card's own text (date, status, figures, flags) is its name: one aria-label only, on the desktop link.
    assert.equal(
        (
            month.match(
                /:aria-label="`Open day, \$\{longDate\(entry\.row\.date\)\}`"/g,
            ) ?? []
        ).length,
        1,
    );
    assert.ok(month.includes('Open day <span aria-hidden="true">›</span>'));

    // Owner, 8 Dec 2026: the Collect and close pills replace the Daily view and Month view header shortcuts.
    for (const [source, description] of [
        [month, 'view.branch'],
        [daily, 'day.branch'],
    ]) {
        assert.match(
            source,
            new RegExp(
                `<PageHeader title="Collect and close" :description="${description}" />`,
            ),
        );
    }

    assert.match(daily, /<CollectCloseTabs current="cash" \/>/);
    assert.match(month, /<CollectCloseTabs current="month" \/>/);
});

test('the month bar is a labelled nav and the current month cannot go forward', () => {
    assert.ok(month.includes('aria-label="Month"'));
    assert.match(
        month,
        /:aria-disabled="\s*view\.nextMonth === null \|\| loading \? 'true' : undefined\s*"/,
    );
    assert.match(
        month,
        /:aria-disabled="\s*view\.previousMonth === null \|\| loading\s+\?\s+'true'\s+:\s+undefined\s*"/,
    );
    assert.match(month, /if \(month === null \|\| loading\.value\)/);
});

test('statuses have explicit tones and flags are text with an icon, never colour alone', () => {
    for (const line of [
        "approved: { label: 'Approved', tone: 'success' }",
        "waiting: { label: 'Waiting for approval', tone: 'warning' }",
        "returned: { label: 'Returned', tone: 'danger' }",
        "not_counted: { label: 'Not counted', tone: 'danger' }",
        "open: { label: 'Open', tone: 'neutral' }",
    ]) {
        assert.ok(month.includes(line), line);
    }

    // Flags show only what the badge does not already say; missed and unapproved days keep the border.
    assert.doesNotMatch(month, /'No count'|'Not approved'/);
    assert.ok(month.includes("row.flags.includes('changed_after_approval')"));
    // A month with no counts never reads as "Matches".
    assert.equal(
        (month.match(/view\.summary\.countsShown === 0\s*\?\s*'—'/g) ?? [])
            .length,
        3,
    );
    assert.ok(month.includes('No counts this month.'));
    assert.ok(
        month.includes(
            'Expected cash changed after approval. The approved figures are shown.',
        ),
    );
    assert.ok(month.includes('aria-hidden="true"'));
    assert.ok(month.includes('border-l-4 border-l-warning'));
    assert.ok(month.includes('Day not ended.'));
    assert.doesNotMatch(month, /emerald|amber/);
});

test('money allows minus and the difference reads short or over', () => {
    assert.ok(month.includes('(sen < 0 ? `−${myr(-sen)}` : myr(sen))'));
    assert.ok(month.includes("${sen < 0 ? 'short' : 'over'}"));
    assert.ok(month.includes("? 'Matches'"));
    // Nine columns do not fit below 1024 px: cards until lg.
    assert.ok(month.includes('class="hidden lg:block"'));
    assert.ok(month.includes('class="space-y-2 lg:hidden"'));
    assert.ok(month.includes(', this is the current month'));
    assert.ok(
        month.includes(
            'Totals of the counts shown; days not counted add nothing.',
        ),
    );
    assert.ok(month.includes("'So far this month'"));
});

test('empty, loading and error states are shown', () => {
    // Days before the branch's first count are not alarms; a whole month before it shows only an empty state.
    assert.ok(
        month.includes(
            "before_start: { label: 'Not in use yet', tone: 'neutral' }",
        ),
    );
    assert.ok(
        month.includes(
            '`Cash closing started on ${plainDate(view.startsOn)}.`',
        ),
    );
    assert.ok(month.includes('No cash counts in {{ monthTitle }}.'));
    assert.equal((month.match(/v-if="!view\.beforeStart"/g) ?? []).length, 3);
    assert.ok(month.includes("'border-l-4 border-l-transparent'"));
    // Layout C (owner, 8 Dec 2026): the day list replaces the table; both lists say when a month is loading.
    assert.equal((month.match(/:aria-busy="loading"/g) ?? []).length, 2);
    assert.ok(
        month.includes(':title="`Could not load ${titleOf(lastTried)}`"'),
    );
    assert.ok(month.includes('Still showing ${monthTitle}.'));
    assert.ok(month.includes('onHttpException'));
    assert.ok(month.includes('onNetworkError'));
    assert.ok(month.includes('@click="goTo(lastTried)"'));
    assert.ok(month.includes('class="block min-h-11'));
});
