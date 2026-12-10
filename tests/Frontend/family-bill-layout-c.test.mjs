import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Layout C for the Family bill popup (owner, 8 Dec 2026).
const page = readFileSync(
    new URL('../../resources/js/pages/Billing/Family.vue', import.meta.url),
    'utf8',
);

test('the family total and what each person owes sit in one blue card', () => {
    const hero = page.slice(
        page.lastIndexOf(
            '<section',
            page.indexOf('data-testid="family-bill-total"'),
        ),
        page.indexOf('data-testid="family-bill-members"'),
    );
    assert.match(hero, /linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);
    assert.match(hero, /myr\(family\.totalDueNowSen\)/);
    assert.match(hero, /v-for="member in family\.members"/);
    // A bill waiting for correction never shows an amount.
    assert.match(hero, /member\.invoice\.correctionHold\s*\?\s*'–'/);
});

test('one line per person, with items and Remove behind a toggle', () => {
    assert.match(page, /:aria-expanded="isOpen\(member\.visitNumber\)"/);
    assert.match(page, /v-if="isOpen\(member\.visitNumber\)"/);
    const details = page.slice(
        page.indexOf('data-testid="family-bill-member-details"'),
    );
    assert.ok(details.indexOf('askRemove(') > 0, 'Remove sits in the details');
});

test('the finish bar submits the payment form and stays in view', () => {
    assert.match(page, /id="family-pay-form"/);
    assert.match(page, /form="family-pay-form"/);
    assert.match(page, /sticky bottom-0/);
    assert.match(page, /:disabled="busy \|\| !canSubmit"/);
    assert.equal((page.match(/Take family payment/g) ?? []).length, 1);
});

test('no outlined boxes; payment methods and fields are pills', () => {
    assert.doesNotMatch(page, /rounded-\[14px\] border/);
    assert.match(page, /role="radio"[\s\S]*?rounded-full border/);
    assert.match(page, /const fieldClass =\s*'mt-1 h-10 w-full rounded-full/);
});
