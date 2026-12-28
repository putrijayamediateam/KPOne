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

// Billing and Panel build, page 3 (prototype, owner 23 Dec 2026): one "Still owed" card with five filter buttons and
// an amber total; no help card (owner, 22 Dec 2026).
test('the totals sit in the Still owed card with the filter buttons and an amber total', () => {
    const hero = page
        .split('data-testid="pay-later-totals"')[1]
        .split('</section>')[0];
    assert.ok(hero.includes('v-for="choice in WHICH"'));
    assert.match(hero, /:aria-pressed="which === choice\.key"/);
    assert.ok(hero.includes('bg-warning-wash'));
});

test('there is no help card and the repeated summary is gone', () => {
    assert.doesNotMatch(page, /<HelpfulInfo/);
    assert.doesNotMatch(
        page,
        /Today at a glance|Return to Workspace|showPanel/,
    );
});

test('cards and rows are soft, with no outlines', () => {
    assert.doesNotMatch(page, /rounded-xl border bg-card|border-warning\/25/);
    assert.equal(page.split('rounded-2xl bg-card').length - 1, 1);
    assert.equal(page.split('rounded-[18px] bg-card').length - 1, 2);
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

// Billing and Panel build, page 3: a table row opens the bill; Open billing and Take do not open it twice.
test('a row opens the bill; its buttons stop the row click', () => {
    assert.match(page, /@click="openRow\(\$event, row\.url\)"/);
    assert.match(
        page,
        /:aria-label="`Open billing for \$\{row\.visitNumber\}`"\s+@click\.stop/,
    );
    assert.match(page, /@click\.stop="startTake\(row\)"/);
});
