// Page 37 (layout C, owner 2026-12-08): the completed Invoice uses the blue top card from Manage payments,
// shows the money once, has one way back and one Print invoice, and keeps Activity in its drawer.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const invoice = readFileSync(
    new URL('../../resources/js/pages/Billing/Invoice.vue', import.meta.url),
    'utf8',
);

test('one way back: the back link stays and the separate X close is gone; Escape still closes', () => {
    assert.match(invoice, /<BackLink :href="invoice\.links\.back"/);
    assert.doesNotMatch(invoice, /aria-label="Close"/);
    assert.match(invoice, /event\.key === 'Escape'/);
});

test('the blue card holds the patient, Amount due now and four tiles', () => {
    const hero = invoice
        .split('data-testid="invoice-hero"')[1]
        .split('data-testid="invoice-columns"')[0];
    assert.match(invoice, /rgba\(0,122,255,0\.16\)/);
    assert.ok(hero.includes('{{ invoice.patient.name }}'));
    assert.ok(hero.includes('Amount due now'));
    assert.ok(hero.includes('invoice.financial.state.due_now'));
    assert.match(hero, /v-for="\[label, amount\] in tiles"/);
    assert.match(
        invoice,
        /\['Total', props\.invoice\.financial\.state\.total\],\s*\.\.\.totals\.value/,
    );
    assert.equal(invoice.split('Amount due now').length - 1, 1);
});

test('one Print invoice: only the documents list prints', () => {
    assert.equal(invoice.split("'Print invoice'").length - 1, 1);
    assert.doesNotMatch(invoice, /label="Print invoice"/);
});

test('soft cards, no outlined columns, and Activity only in its drawer', () => {
    assert.doesNotMatch(invoice, /rounded-xl border bg-card/);
    assert.match(invoice, /<InvoiceActivityDrawer/);
    assert.doesNotMatch(invoice, /<InvoiceActivityList|invoice-timeline/);
    assert.doesNotMatch(invoice, /<Button[\s>]/);
});

test('a reversed receipt amount is struck through', () => {
    assert.match(
        invoice,
        /isReversed\(payment\) &&\s+'text-muted-foreground line-through'/,
    );
});
