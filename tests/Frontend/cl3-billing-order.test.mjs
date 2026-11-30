import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) => readFileSync(p, 'utf8');
const visit = read('resources/js/components/billing/BillingWorkspace.vue');
const invoice = read('resources/js/pages/Billing/Invoice.vue');
const history = read('resources/js/pages/Visits/History.vue');

test('visit Billing at 390: patient name, then the invoice lines, then Due now and Payment method, then Bill to and the notes (order classes)', () => {
    assert.match(visit, /data-testid="billing-patient-phone"/);
    assert.match(visit, /max-lg:order-2[^"]*max-lg:flex-col/);
    assert.match(
        visit,
        /max-lg:-order-2"\s+data-testid="billing-due-now-hero"/,
    );
    assert.match(visit, /bg-card-quiet p-3 max-lg:-order-1/);
    assert.match(visit, /gap-3 max-lg:order-3"/);
});

test('the chosen payment method has a clear selected look and keeps its handler', () => {
    assert.match(
        visit,
        /border-2 border-primary bg-primary\/10 font-semibold text-link/,
    );
    assert.match(visit, /@click="form\.method = method\.code"/);
});

test('completed Invoice at 390: the summary comes first, one Print invoice stays beside the document, Visitation completed is muted', () => {
    assert.match(invoice, /max-lg:-order-1"\s+data-testid="invoice-right"/);
    assert.match(invoice, /'max-lg:hidden'/);
    assert.match(invoice, /bg-muted text-muted-foreground opacity-100/);
    assert.match(invoice, /data-testid="invoice-completed"/);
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
