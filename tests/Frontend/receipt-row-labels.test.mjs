import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const panel = readFileSync(
    new URL(
        '../../resources/js/components/inventory/InventoryOperationsPanel.vue',
        import.meta.url,
    ),
    'utf8',
);

// DD-12 follow-up from the STK-10B design review: the Post receipt row shows a visible label on every field,
// so nothing relies on placeholder text that is cut off at 1440 px.
// Page 5 (owner, 22 Dec 2026): the receive form is the prototype's table, so each column heading is the visible
// label and every field's accessible name contains it (WCAG 2.5.3).
test('every Post receipt field has a visible label and its accessible name contains the visible label (WCAG 2.5.3)', () => {
    for (const heading of ['Counted', 'Expiry', 'Batch']) {
        assert.match(panel, new RegExp(`<th>${heading}</th>`));
    }
    for (const name of [
        'counted, quantity this receipt',
        'expiry date',
        'batch, received batch number',
    ]) {
        assert.match(
            panel,
            new RegExp(`:aria-label="\`\\$\\{line\\.sku\\} ${name}\`"`),
            name,
        );
    }

    assert.doesNotMatch(panel, /placeholder="Batch number"/);
    assert.doesNotMatch(panel, /placeholder="Quantity this receipt"/);
    assert.match(
        panel,
        />On the DO \(\{\{ line\.stockUnit \}\},\s+optional\)</,
    );
});
