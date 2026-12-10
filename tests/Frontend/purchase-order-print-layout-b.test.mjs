import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/PurchaseOrderPrint.vue',
        import.meta.url,
    ),
    'utf8',
);

// Page 61 (owner pick B, 9 Dec 2026): only the screen above the sheet changes.
test('the shared back button replaces the ghost Inventory link', () => {
    assert.match(page, /<BackLink href="\/inventory" label="Inventory" \/>/);
    assert.doesNotMatch(page, /← Inventory/);
});

test('a blue card names the order, its state and Print, and never prints', () => {
    assert.match(
        page,
        /rgba\(0,122,255,0\.16\)[\s\S]*?print:hidden"[\s\S]*?data-testid="po-toolbar"/,
    );
    assert.match(page, /data-testid="po-state"/);
    assert.match(
        page,
        /:label="order\.isOrder \? 'Approved' : 'Not an order'"/,
    );
    assert.match(page, /data-testid="po-figures"/);
    assert.match(
        page,
        /class="min-h-11 w-full rounded-full px-\[22px\] font-semibold[^"]*"\s+data-testid="po-print"/,
    );
});

test('the sheet keeps its paper wording and one h1', () => {
    assert.equal(page.match(/<h1\b/g).length, 1);
    assert.match(page, /PURCHASE ORDER/);
    assert.match(page, /Prices as agreed with the supplier\./);
});
