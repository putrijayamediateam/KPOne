import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 40, layout B (owner, 9 Dec 2026): the month's days on the left, the chosen day in a blue card on the
// right, counting and returning as popups.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Billing/CashClosings.vue',
        import.meta.url,
    ),
    'utf8',
).replace(/\s+/g, ' ');

// Owner pick A (24 Dec 2026): one checklist card for the chosen day, then the recent days with the same filters.
test('a checklist card for the chosen day, then a filtered list of days', () => {
    assert.match(page, /data-testid="cash-step"/);
    assert.match(page, /data-testid="terminal-step"/);
    assert.match(page, /<SlidingPill \/>/);
    assert.match(page, /:aria-pressed="filter === option\.key"/);
    assert.match(
        page,
        /rounded-full bg-primary px-1\.5 py-px text-\[11px\] font-semibold text-primary-foreground tabular-nums/,
    );
    assert.match(page, /data-testid="cash-day-row"/);
    assert.match(page, /data-testid="cash-day-card"/);
    // Billing and Panel build, page 4: a white card, and no helpful info (owner, 22 Dec 2026).
    assert.match(page, /<OperationalTable label="Cash days"/);
    assert.doesNotMatch(page, /HelpfulInfo|rgba\(0,122,255,0\.16\)/);
});

test('one day chooser and no repeated filler', () => {
    assert.doesNotMatch(page, /Not shown here/);
    assert.doesNotMatch(page, /Hide helpful info/);
    assert.doesNotMatch(page, /Related pages/);
    assert.doesNotMatch(page, /Today at a glance/);
    assert.doesNotMatch(page, /@change="pickDay"/);
});

test('counting and returning open as popups', () => {
    assert.match(page, /<Dialog :open="counting"/);
    assert.match(page, /data-testid="cash-count-form"/);
    assert.match(page, /@click="returning = closing"/);
    assert.match(
        page,
        /@confirm="returning && decide\(returning, 'returned'\)"/,
    );
});

// Q1 (owner, 9 Dec 2026): the rule stays; a count sent before the day ends warns that payments pause.
test('a same-day count warns that payments pause until approval or return', () => {
    assert.match(
        page,
        /<p v-if="!day\.dayEnded" class="rounded-xl bg-warning-wash p-3 text-sm text-warning-strong" role="note" data-testid="cash-count-pause-warning" >/,
    );
    assert.match(
        page,
        /Counting now pauses new payments for the rest of today, until it's approved after midnight or returned\./,
    );
});
