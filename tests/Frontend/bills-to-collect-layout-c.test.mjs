// Page 39 (layout C, owner 2026-12-08): Bills to collect uses the blue top card from Manage payments and Invoice,
// sliding All / Past due pills, soft rows, and its help text once, folded.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Billing/PayLaterCollections.vue',
        import.meta.url,
    ),
    'utf8',
);

test('the totals sit in the blue card with sliding All / Past due pills', () => {
    const hero = page
        .split('data-testid="pay-later-totals"')[1]
        .split('</section>')[0];
    assert.match(page, /rgba\(0,122,255,0\.16\)/);
    assert.ok(hero.includes('<SlidingPill />'));
    assert.match(
        hero,
        /:aria-pressed="\s*collections\.overdueOnly === choice\.overdue\s*"/,
    );
});

test('the help text is shown once, folded, and the repeated summary is gone', () => {
    assert.match(page, /<HelpfulInfo/);
    assert.equal(
        page.split('This list does not record anything.').length - 1,
        1,
    );
    assert.doesNotMatch(
        page,
        /Today at a glance|Return to Workspace|showPanel/,
    );
});

test('cards and rows are soft, with no outlines', () => {
    assert.doesNotMatch(page, /rounded-xl border bg-card|border-warning\/25/);
    assert.equal(page.split('rounded-2xl bg-card').length - 1, 2);
});

// Page 39 (owner 2026-12-08): many patients stay tidy: one line per bill, grouped by urgency, details on a click.
test('bills are grouped Past due, Due within 7 days, Later, each heading with its count and total', () => {
    for (const label of ["'Past due'", "'Due within 7 days'", "'Later'"]) {
        assert.ok(page.includes(`label: ${label}`), label);
    }

    assert.match(
        page,
        /row\.daysOverdue > 0\s*\?\s*0\s*:\s*dayNumber\(row\.dueDate\) - today <= 7\s*\?\s*1\s*:\s*2/,
    );
    assert.match(
        page,
        /\{\{ group\.label \}\} · \{\{ group\.rows\.length \}\} ·\s*\{\{ myr\(group\.totalSen\) \}\}/,
    );
});

test('the day maths reads the server dates as calendar days', () => {
    const source = page.match(
        /const MONTHS = \[[^\]]+\];\s*const dayNumber = \(date: string\) => \{[\s\S]*?\n\};/,
    )[0];
    const dayNumber = new Function(
        `${source.replace('(date: string)', '(date)')}; return dayNumber;`,
    )();
    assert.equal(dayNumber('15 Dec 2026') - dayNumber('8 Dec 2026'), 7);
    assert.equal(dayNumber('1 Jan 2027') - dayNumber('31 Dec 2026'), 1);
    assert.ok(Number.isNaN(dayNumber('Now')));
});

test('a row opens its details with a labelled button; Open billing does not toggle it', () => {
    assert.match(page, /:aria-expanded="isOpen\(row\.invoiceNumber\)"/);
    assert.match(page, /@click\.stop="toggle\(row\.invoiceNumber\)"/);
    assert.match(
        page,
        /:aria-label="`Open billing for \$\{row\.visitNumber\}`"\s+@click\.stop/,
    );
    assert.match(page, /v-if="isOpen\(row\.invoiceNumber\)"/);
});
