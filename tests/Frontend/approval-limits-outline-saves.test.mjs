import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Daniel's note (2026-11-16): Approval Limits had a filled Save on every
// approver row. The row Saves are outline; "Save threshold" stays the page's one
// filled action.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/BillingApprovalLimits/Index.vue');
const threshold = read(
    'resources/js/components/billing/InvoiceAdjustmentThreshold.vue',
);

// Page 10 (owner, 28 Dec 2026): the row now has Change and Clear limit, both quiet.
test('approval limit row buttons are outline buttons', () => {
    for (const action of ['openEdit', 'askClear']) {
        assert.match(
            page,
            new RegExp(
                `<Button\\s+type="button"\\s+variant="outline"[^>]*@click="${action}\\(row\\)"`,
            ),
            action,
        );
    }
});

test('Save threshold stays the one filled action', () => {
    const button = threshold.match(/<Button[^>]*>\s*Save threshold/);
    assert.ok(button, 'Save threshold button');
    assert.doesNotMatch(button[0], /variant=/);
});
