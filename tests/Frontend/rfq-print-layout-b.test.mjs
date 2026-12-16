// Page review 64 (owner pick 9 Dec 2026, layout B): the RFQ print gets the PO print's look above the sheet.
// The A4 sheet, its wording and its no-price rule stay as they were (stk48-rfq.test.mjs).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/Inventory/RfqPrint.vue', import.meta.url),
    'utf8',
);

test('the standard round back button returns to the quote round', () => {
    assert.match(page, /<BackLink :href="roundUrl" label="Quote round" \/>/);
    assert.match(
        page,
        /`\/inventory\/rfqs\/rounds\/\$\{props\.rfq\.roundPublicId\}`/,
    );
    assert.doesNotMatch(page, /← Quote round/);
});

test('a blue card shows the number, status, supplier, three figures and the rounded Print button; hidden on paper', () => {
    const toolbar = page.slice(
        page.indexOf('data-testid="rfq-toolbar"') - 400,
        page.indexOf('<article'),
    );
    assert.match(
        toolbar,
        /bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/,
    );
    assert.match(toolbar, /print:hidden/);
    assert.match(toolbar, /\{\{ rfq\.number \}\}/);
    assert.match(toolbar, /rfqStatusLabel\[rfq\.status\]/);
    assert.match(toolbar, /\{\{ rfq\.supplier\.name \}\}/);

    for (const label of ['Items', 'Please quote by', 'Date']) {
        assert.ok(toolbar.includes(label), label);
    }

    assert.match(toolbar, /rounded-full px-\[22px\] font-semibold/);
    assert.match(toolbar, /KPJaya does not send this/);
});

test('the sheet is unchanged in style: white A4 with the same letterhead and table', () => {
    assert.match(page, /class="rfq-sheet document-print"/);
    assert.match(page, /REQUEST FOR QUOTATION/);
    assert.match(page, /background: #fff;/);
});
