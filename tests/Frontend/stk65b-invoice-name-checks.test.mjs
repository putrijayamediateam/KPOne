import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

// STK-65b (owner pick C, 16 Dec 2026): a dark island with the count opens a pop-up (owner, 29 Dec 2026), one name at a time.
test('the price list shows unknown invoice names as a dark island that opens a pop-up', () => {
    const page = read('resources/js/pages/Inventory/SupplierTerms.vue');
    const panel = read(
        'resources/js/components/inventory/InvoiceNameChecks.vue',
    );

    assert.match(page, /<InvoiceNameChecks/);
    assert.doesNotMatch(page, /look|data-preview-only/);
    assert.match(panel, /bg-\[#1c1c1e\]/);
    assert.match(panel, /data-testid="name-checks-sheet"/);
    assert.match(panel, /data-testid="name-check-preview"/);
    assert.match(panel, /confirm-actions/);
    assert.match(
        panel,
        /\/inventory\/invoice-name-checks\/\$\{check\.publicId\}\/\$\{decision\}/,
    );
});

test('recording an invoice sends a typed name per line only when one was typed', () => {
    const page = read('resources/js/pages/Inventory/SupplierInvoices.vue');

    assert.match(page, /data-testid="invoice-line-name"/);
    assert.match(page, /invoice_name: form\.names\[line\.publicId\]/);
});
