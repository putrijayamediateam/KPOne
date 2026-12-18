import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Prototype (owner, 18 Dec 2026): Stock adjustment offers three types, then the reasons of the chosen type.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/UpdateStock.vue',
        import.meta.url,
    ),
    'utf8',
);

test('Stock adjustment shows Stock in, Stock out and Transfer, each with its own reasons', () => {
    for (const title of ["'Stock in'", "'Stock out'", "'Transfer'"]) {
        assert.ok(page.includes(`title: ${title}`), title);
    }

    assert.match(page, /key: 'receive',\s+kind: 'in'/);
    assert.match(page, /key: 'writeoff',\s+kind: 'out'/);
    assert.match(page, /key: 'transfer',\s+kind: 'transfer'/);
    // Reasons follow the chosen type, and a type shows only when the person may use one of its reasons.
    assert.match(
        page,
        /allowed\.filter\(\(choice\) => choice\.kind === kind\.value\)/,
    );
    assert.match(page, /data-testid="stock-adjustment-type"/);
});
