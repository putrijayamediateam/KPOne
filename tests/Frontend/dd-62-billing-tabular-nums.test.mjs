import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// DD-62 (Billing part): the money on Approval Limits (the table and the ringgit inputs) uses tabular figures so amounts line up.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/BillingApprovalLimits/Index.vue',
        import.meta.url,
    ),
    'utf8',
);

test('DD-62: approval limits and their ringgit inputs use tabular-nums', () => {
    assert.equal([...page.matchAll(/<td class="tabular-nums">/g)].length, 2);
    assert.match(page, /const box =\s*'[^']*tabular-nums/);
    assert.equal(
        [...page.matchAll(/:class="box"\s+inputmode="decimal"/g)].length,
        2,
    );
});
