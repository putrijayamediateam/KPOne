import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Inventory/SupplierInvoices.vue');
const flat = page.replace(/\s+/g, ' ');

// Page 44 (owner, 8 Dec 2026): Supplier bills is a tab of the Purchasing hub. STK-66b (owner, 15 Dec 2026): the hub is
// reached from the side menu's Purchasing row, not a hub link row on the Stock page.
test('the Purchasing hub links to Supplier invoices', () => {
    assert.match(
        read('resources/js/lib/inventory-hubs.ts'),
        /label: 'Supplier bills',\s+href: '\/inventory\/supplier-invoices'/,
    );
    assert.match(
        read('app/Domain/Access/ShellMenu.php'),
        // UI parity (owner, 18 Dec 2026): the side panel's Inventory department has 3 menus; Inventory holds Purchasing.
        /'Inventory' => \[[^\]]*'\/inventory\/supplier-invoices'/,
    );
});

test('amounts appear only when the server sends them to a cost holder', () => {
    assert.match(page, /v-if="invoices\.showAmounts"/);
    assert.match(
        flat,
        /Invoice amounts are shown only to a Director or Finance Officer\./,
    );
    assert.match(page, /KPJaya pays nothing/);
    // Without cost, a line shows the quantity check only.
    assert.match(page, /'Quantity matches'/);
    assert.match(page, /v-if="line\.result"/);
});

test('the recorder is never offered Accept or Reject', () => {
    assert.match(page, /<template v-if="!current\.recordedByYou">/);
    assert.match(
        flat,
        /You recorded this invoice, so a different Finance Officer must decide it\./,
    );
});

test('the decision dialog asks for a fixed reason and a note for Other', () => {
    for (const label of [
        'Price agreed with supplier',
        'Credit note expected',
        'Wrong quantity',
        'Not our order',
    ]) {
        assert.ok(page.includes(label), label);
    }

    assert.match(page, /'Add a note to explain why\.'/);
    assert.match(page, /id="decision-note-error"\s+role="alert"/);
    assert.match(page, /\?\.focus\(\)/);
    assert.match(page, /min-h-11 items-center gap-2 text-sm lg:min-h-9/);
});

test('each line is entered, with 0 for a line not on the invoice', () => {
    assert.match(flat, /Use 0 for a line that is not on it\./);
    assert.match(page, /idempotency_key: form\.key/);
    // The recorder copies the quantity from the paper invoice; nothing is pre-filled.
    assert.match(page, /\{ quantity: '', total: '' \}/);
    assert.match(
        page,
        /:aria-describedby="`invoice-line-\$\{index\}-quantity-error`"/,
    );
    assert.match(page, /Checked against the sum of the\s+lines\./);
});

test('design round 2: our error pattern, no browser bubbles, money that never wraps', () => {
    assert.match(page, /data-testid="record-invoice"\s+novalidate/);
    assert.match(page, /'Enter the quantity\.'/);
    assert.match(page, /'Enter the line total\.'/);
    assert.match(
        page,
        /\[data-testid="record-invoice"\] \[aria-invalid="true"\]/,
    );
    assert.match(page, /:disabled="busy"\s*>Record invoice/);
    assert.match(page, /`RM\\u00a0\$\{rm\(sen\)\}`/);
    assert.doesNotMatch(page, /RM \{\{/);
    assert.match(page, /'higher' : 'lower'/);
    assert.match(
        flat,
        /Amounts you enter are visible to a Director or Finance Officer only\./,
    );
    assert.match(page, /Pick a reason to continue\./);
    assert.match(page, /This cannot be undone\./);
});

test('STK-51: only a Finance Officer decides; the Director sees the list read only', () => {
    assert.match(page, /v-if="!invoices\.can\.view"/);
    assert.match(page, /data-testid="read-only-decision"/);
    assert.match(
        flat,
        /A Finance Officer who did not record this invoice decides it\. You can see it, but not accept or reject it\./,
    );
    assert.match(
        flat,
        /recorded by an Account Assistant or Finance Officer and approved by a Finance Officer\./,
    );
    assert.doesNotMatch(flat, /Finance Officer or Director/);
});
