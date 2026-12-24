import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/FinancialWork/Index.vue',
        import.meta.url,
    ),
    'utf8',
);

test('page 117 Billing desk: no Return button on the finance list, branch and count as the description', () => {
    // Billing and Panel build, page 2 (prototype): neither list has a Return to Workspace button.
    assert.doesNotMatch(page, /#actions>/);
    assert.match(page, /'Billing desk'/);
    // Billing and Panel build, page 1 (prototype): the subtitle names the list and the branch; the count sits on the card.
    assert.match(page, /`Finalized invoices · \$\{props\.work\.branch\}`/);
    assert.match(
        page,
        /\$\{props\.work\.total === 1 \? 'invoice' : 'invoices'\}/,
    );
});

test('page 117 Billing desk layout A: one fitted table with a column per part, Total and a Review link', () => {
    assert.match(
        page,
        /<OperationalTable[\s\S]*?\bfit\b[\s\S]*?data-testid="billing-desk-list"/,
    );

    for (const label of ['Received', 'Panel', 'Pay later', 'Due now']) {
        assert.match(page, new RegExp(`label: '${label}'`));
    }

    assert.match(page, />\s*Total\s*<\/th>/);
    assert.match(page, /@click="openRow\(\$event, row\.reviewUrl\)"/);
    assert.match(page, /:aria-label="`Review \$\{row\.invoiceNumber\}`"/);
    // Billing and Panel build, page 1 (prototype): every part shows its amount, RM 0.00 included.
    assert.match(page, /\{\{ myr\(row\.state\[part\.key\]\) \}\}/);
    assert.doesNotMatch(page, /money-bar/);
});

test('page 117 Billing desk layout A: the column count matches the header (self-check)', () => {
    const parts = page.match(/const PARTS = \[([\s\S]*?)\] as const;/)[1];
    const count = (parts.match(/key:/g) ?? []).length;
    assert.equal(count, 4);
    // Patient, the four parts, Total and the action column; Branch only when rows differ.
    assert.match(
        page,
        /PARTS\.length \+ 3 \+ \(singleBranch\.value \? 0 : 1\)/,
    );
});
