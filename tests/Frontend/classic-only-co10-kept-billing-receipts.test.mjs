// Classic only, CO-10: the Classic half of bil-25-receipt-status-badges, kept when the V2 receipt badge was removed.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const invoice = read('resources/js/pages/Billing/Invoice.vue');
const workspace = read('resources/js/components/billing/BillingWorkspace.vue');

const invoiceRow = invoice
    .split('data-testid="invoice-payments"')[1]
    .split('</ul>')[0];
// Billing page 5 (owner pick A, 24 Dec 2026): the read-only Billing receipt list left the one bill pop-up.

test('the Invoice receipt rows show "time · status" as plain text', () => {
    for (const [name, row, field] of [['Invoice', invoiceRow, 'payment']]) {
        const flat = row.replace(/\s+/g, ' ');
        assert.ok(
            flat.includes(
                `{{ ${field}.receivedAt }} <span >· <span class="capitalize">{{ ${field}.status }}</span></span >`,
            ),
            `${name}: plain "time · status"`,
        );
        assert.doesNotMatch(row, /<StatusBadge|v2:/);
    }
});

test('a reversed receipt stays grey on the Billing receipt badges', () => {
    assert.match(
        workspace,
        /const receiptTone = \(status: string\) =>\s+status === 'reversed' \? \('neutral' as const\) : undefined;/,
    );

    const badges =
        workspace.match(
            /<StatusBadge\s+:status="receipt\.status"\s+:tone="receiptTone\(receipt\.status\)"/g,
        ) ?? [];
    assert.equal(badges.length, 2);
    assert.doesNotMatch(
        workspace,
        /<StatusBadge :status="receipt\.status" \/>/,
    );
});
