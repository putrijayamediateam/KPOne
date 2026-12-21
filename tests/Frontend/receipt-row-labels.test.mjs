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
test('every Post receipt field has a visible label and its accessible name contains the visible label (WCAG 2.5.3)', () => {
    for (const [label, name] of [
        ['Batch number \\(required\\)', 'received batch number'],
        ['Expiry date \\(required\\)', 'expiry date'],
        [
            'Quantity this receipt \\(\\{\\{ line\\.stockUnit \\}\\},\\s+required\\)',
            'quantity this receipt',
        ],
    ]) {
        assert.match(
            panel,
            new RegExp(
                `<label class="grid min-w-0 gap-1 text-xs"\\s+><span>${label}</span>\\s*<\\w+[\\s\\S]{0,160}?:aria-label="\`\\$\\{line\\.sku\\} ${name}\`"`,
            ),
            label,
        );
    }

    assert.doesNotMatch(panel, /placeholder="Batch number"/);
    assert.doesNotMatch(panel, /placeholder="Quantity this receipt"/);
    assert.match(
        panel,
        /class="grid items-start gap-2 rounded-\[18px\] bg-card-quiet p-3\.5 sm:grid-cols-2 xl:grid-cols-4"/,
    );
});
