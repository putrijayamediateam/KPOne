// Page review 65 (owner pick 9 Dec 2026, layout B): blue status card, list | invoice, decision and payment inside it.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/SupplierInvoices.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('a table of bills and the bill in a pop-up; no third Decide column', () => {
    assert.match(page, /<h2 class="text-base font-bold">Supplier bills<\/h2>/);
    assert.match(page, /data-testid="bill-popup"/);
    assert.doesNotMatch(page, /Decide this invoice/);
    assert.doesNotMatch(page, /Nothing to decide here/);
    assert.doesNotMatch(page, /rounded-\[14px\] border bg-card/);
});

test('Accept and Reject sit on a waiting invoice; Accept is the bold button; the recorder still cannot decide', () => {
    const decision = page.slice(page.indexOf('data-testid="invoice-decision"'));
    assert.match(page, /v-if="!recordOpen && current\.status === 'waiting'"/);
    assert.match(
        decision,
        /rounded-full px-\[22px\] font-semibold[\s\S]{0,120}data-testid="decide-accept"/,
    );
    assert.match(decision, /<template v-if="!current\.recordedByYou">/);
    assert.match(
        flat,
        /You recorded this invoice, so a different Finance Officer must decide it\./,
    );
});

test('payment sits inside the invoice; no access shows the shared empty state', () => {
    const invoice = page.slice(page.indexOf('<template v-else-if="current">'));
    assert.match(invoice, /data-testid="invoice-payment"/);
    assert.match(
        page,
        /<EmptyState\s+v-if="!invoices\.can\.view"[\s\S]{0,300}data-testid="no-invoice-access"/,
    );
});
