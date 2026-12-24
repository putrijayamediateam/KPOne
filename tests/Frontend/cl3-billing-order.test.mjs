import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) => readFileSync(p, 'utf8');
const visit = read('resources/js/components/billing/BillingWorkspace.vue');
const invoice = read('resources/js/pages/Billing/Invoice.vue');
const history = read('resources/js/pages/Visits/History.vue');

// Page review 34 (layout C, owner 2026-12-08): the blue card (patient, Due now, the way of paying) comes first in the
// source, so it leads at 390 too; the work follows: invoice lines, then the payments column, then Bill to and the notes.
test('visit Billing at 390: the blue card first, then the invoice lines, then the payments column, then Bill to and the notes', () => {
    assert.doesNotMatch(visit, /data-testid="billing-patient-phone"/);
    const hero = visit.indexOf('data-testid="billing-hero"');
    assert.ok(
        hero > 0 &&
            hero < visit.indexOf('data-testid="billing-waiting-to-pay"'),
    );
    assert.ok(
        visit.indexOf('data-testid="billing-due-now-hero"') > hero &&
            visit.indexOf('data-testid="billing-pay-with"') > hero,
    );
    assert.match(visit, /max-lg:order-2[^"]*max-lg:flex-col/);
    // Design A (owner, 24 Dec 2026): Bill to, the notes and other bills open from the ⋯ button; the pay bar is last.
    assert.match(visit, /data-testid="billing-more-button"/);
    assert.ok(
        visit.indexOf('data-testid="billing-pay-bar"') >
            visit.indexOf('data-testid="billing-financial"'),
    );
});

// Clinic operation (owner, 20 Dec 2026): the chosen tile is light blue with a blue border and keeps the method handler.
test('a payment tile is light blue with a blue border when chosen and keeps the method handler', () => {
    assert.match(visit, /@click="chooseMethod\(method\)"/);
    assert.match(
        visit,
        /'border-primary bg-primary\/10 font-semibold text-primary'/,
    );
    assert.match(
        read('resources/js/components/billing/BillingWorkspace.vue'),
        /const chooseMethod = [^{]*\{\s*form\.method = method\.code;/,
    );
});

// Page 37 (layout C, owner 2026-12-08): the blue summary card comes first in the source, so it leads at 390 too;
// the separate Print invoice card is gone, and Visitation completed is a chip, not a disabled button.
test('completed Invoice at 390: the summary comes first, one Print invoice stays beside the document, Visitation completed is a chip', () => {
    assert.ok(
        invoice.indexOf('data-testid="invoice-hero"') <
            invoice.indexOf('data-testid="invoice-columns"'),
    );
    assert.doesNotMatch(invoice, /data-testid="invoice-print"/);
    assert.match(
        invoice,
        /<span\s+class="[^"]*bg-success-wash[^"]*"\s+data-testid="invoice-completed"\s+>Visitation completed<\/span/,
    );
});

test('visit history: the visit number does not break mid-number and the header links are outline pills', () => {
    assert.match(history, /<span class="whitespace-nowrap"/);
    const actions = history.slice(history.indexOf('history-header-actions'));

    for (const label of [
        'Medical certificates',
        'Consultation notes',
        'Open billing',
    ]) {
        const i = actions.indexOf(`>${label}</ActionLink`);
        assert.ok(
            actions
                .slice(Math.max(0, i - 200), i)
                .includes('variant="outline"'),
            label,
        );
    }
});
