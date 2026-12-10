import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Layout C for Sales targets (owner, 8 Dec 2026).
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Billing/SalesTargets.vue',
        import.meta.url,
    ),
    'utf8',
);

test('the month, the all-branch total and three counts sit in one blue card', () => {
    const hero = page.slice(
        page.indexOf('data-testid="targets-hero"'),
        page.indexOf('aria-label="Branches"'),
    );
    assert.match(page, /linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);

    for (const part of [
        'aria-label="Month"',
        'data-testid="targets-total"',
        "label: 'Reached'",
        "label: 'Behind'",
        "label: 'No target'",
    ]) {
        assert.ok(hero.includes(part), part);
    }
});

test('every line with a target has a progress bar, green once reached', () => {
    assert.equal((page.match(/:style="\{ width: barWidth\(/g) ?? []).length, 2);
    assert.match(page, /branch\.reached \? 'bg-success' : 'bg-primary'/);
    assert.match(page, /Math\.min\(100, Math\.max\(0, row\.percent \?\? 0\)\)/);
});

test('no outlined boxes and the notes fold away', () => {
    assert.doesNotMatch(
        page,
        /rounded-xl border bg-card|rounded-lg border bg-muted/,
    );
    assert.match(page, /<HelpfulInfo/);
    assert.match(page, /rounded-2xl bg-card px-2 py-1 shadow-card/);
});

test('the total counts only branches with a target', () => {
    const body = page.match(
        /const totals = computed\(\(\) => \{([\s\S]*?)\n\}\);/,
    )[1];
    const totalsOf = new Function('view', body);
    const branch = (targetSen, achievedSen, reached) => ({
        targetSen,
        achievedSen,
        reached,
    });
    const totals = totalsOf({
        value: {
            branches: [
                branch(1000000, 400000, false),
                branch(500000, 600000, true),
                branch(null, 999999, false),
            ],
        },
    });
    assert.deepEqual(totals, {
        targetSen: 1500000,
        achievedSen: 1000000,
        percent: 66,
        reached: 1,
        behind: 1,
        noTarget: 1,
    });
});
