// Page review 42 (owner, 9 Dec 2026, layout B): the doctor's read-only bill with items and payments on the left and
// a blue total card on the right (first on a phone). Still read only: no control and no money action.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/Billing/Review.vue', import.meta.url),
    'utf8',
);
const summary = page.slice(
    page.indexOf('data-testid="review-summary"'),
    page.indexOf('lg:col-start-1 lg:row-start-1'),
);

test('two panes at desktop width, with the blue total card on the right and first on a phone', () => {
    assert.match(page, /lg:grid-cols-\[minmax\(0,1\.6fr\)_minmax\(0,1fr\)\]/);
    assert.match(page, /bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);
    assert.match(page, /max-lg:order-first lg:sticky/);
    assert.match(summary, /myr\(review\.invoice\.totals\.totalSen\)/);
    assert.match(summary, /data-testid="review-status"/);
    assert.match(summary, /Due now/);
});

test('soft cards without outlines, the shared badge for a reversed payment and the shared empty state', () => {
    assert.doesNotMatch(page, /rounded-md border/);
    assert.match(
        page,
        /rounded-2xl bg-card px-4 py-3 text-sm shadow-card dark:ring-1 dark:ring-white\/5/,
    );
    assert.match(
        page,
        /<StatusBadge[\s\S]*?label="Reversed"[\s\S]*?data-testid="review-payment-reversed"/,
    );
    assert.match(page, /<EmptyState[\s\S]*?title="Not finalised yet\."/);
});
