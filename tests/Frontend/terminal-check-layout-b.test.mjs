import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Billing and Panel build, page 4 (owner, 24 Dec 2026): the card terminal check is one shared component, shown on
// End of day and on the standalone page. It replaces page 121 layout B (methods list and blue card, 8 Dec 2026).
const page = readFileSync(
    new URL(
        '../../resources/js/components/billing/TerminalCheck.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('the day card lists the latest close per method in a table', () => {
    assert.match(flat, /data-testid="terminal-methods"/);
    assert.match(flat, /data-testid="terminal-method-row"/);
    assert.match(flat, /<OperationalTable/);
    assert.match(flat, /data-testid="terminal-strip"/);
    assert.match(flat, /data-testid="terminal-history"/);
});

test('a close or a correction is recorded in a pop-up', () => {
    assert.match(flat, /data-testid="terminal-record-open"/);
    assert.match(flat, /id="terminal-record"/);
    assert.match(flat, /Record a correction/);
});

test('one day chooser, the form fields unchanged, no duplicate shortcuts', () => {
    assert.equal([...page.matchAll(/<DateField/g)].length, 1);

    for (const id of [
        'payment-method',
        'sales-count',
        'sales-total',
        'refund-count',
        'refund-total',
        'void-count',
        'void-total',
        'batch-reference',
        'variance-reason',
        'close-notes',
    ]) {
        assert.ok(flat.includes(`id="${id}"`), id);
    }

    assert.doesNotMatch(page, /Load day|Hide helpful info|Related pages/);
});
