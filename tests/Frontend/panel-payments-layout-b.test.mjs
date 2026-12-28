import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 8 Dec 2026, page 112 Panel payments, layout B (owner pick): hub header and tabs, the payment in a
// blue card across the top, and the running total with Record payment right under the split.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/PanelRemittances/Index.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('Panel payments sits in the Panel claims hub with no header shortcuts', () => {
    assert.match(flat, /<h1 class="[^"]*" > Panel claims <\/h1>/);
    assert.match(page, /<PanelHubTabs hub="claims" current="payments" \/>/);
    assert.doesNotMatch(page, /PageHeader|Reverse a Panel Payment/);
});

// Billing and Panel rebuild, page 8 (28 Dec 2026): recording is a pop-up over the page, details first, then the split.
test('the payment fields sit in the pop-up, the statement helper with the split', () => {
    const details = page.slice(
        page.indexOf('data-testid="payment-details"'),
        page.indexOf('aria-label="Split the payment"'),
    );

    for (const field of [
        'Amount received (RM)',
        'Date received',
        'Payment reference (optional)',
    ]) {
        assert.ok(details.includes(field), field);
    }

    assert.ok(
        page.indexOf('aria-label="Split the payment"') <
            page.indexOf('@use="useStatement"'),
    );
});

test('the running total and Record payment sit together under the split, and the table has no forced width', () => {
    const summary = page.slice(page.indexOf('data-testid="split-summary"'));
    assert.match(summary, /data-testid="split-left-strip"/);
    assert.ok(summary.includes('Record payment'));
    assert.ok(
        page.indexOf('aria-label="Recorded Panel payments"') <
            page.indexOf('data-testid="split-summary"'),
    );
    assert.doesNotMatch(page, /min-w-\[\d+px\]/);
    assert.doesNotMatch(page, /variant="secondary"/);
    assert.match(flat, /<th scope="col">\s*Patient · visit date\s*<\/th>/);
});
