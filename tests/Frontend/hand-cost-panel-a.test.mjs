import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Enter / Replace cost is the prototype's small pop-up (owner, 23 Dec 2026, inventory pages identical to the prototype).
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/HandCosts.vue',
        import.meta.url,
    ),
    'utf8',
);
const start = page.indexOf('data-testid="hand-cost-sheet"');
const sheet = page.slice(start, page.indexOf('</Dialog>', start));

test('the cost pop-up is small and titled Cost for the SKU', () => {
    assert.match(
        page,
        /form-card sm:max-w-\[480px\][^"]*"\s*data-testid="hand-cost-sheet"/,
    );
    assert.match(sheet, /'Cost for'/);
    assert.match(
        sheet,
        /From the supplier invoice\. Another person checks it\./,
    );
    assert.match(sheet, /data-testid="hand-cost-preview"/);
});

test('cost, reason and invoice number are 10px boxes; the note shows only for Other', () => {
    assert.match(sheet, /id="hand-total"[\s\S]{0,300}rounded-\[10px\]/);
    assert.match(
        sheet,
        /<OperationalSelect[\s\S]{0,400}data-testid="hand-cost-reasons"/,
    );
    assert.match(sheet, /v-if="entry\.reason_code === 'other'"/);
    assert.doesNotMatch(sheet, /<textarea/);
});

test('Back and Save stay locked while saving', () => {
    assert.match(sheet, />\s*Back\s*</);
    assert.match(sheet, /if \(entry\.processing\) event\.preventDefault\(\);/);
    assert.match(sheet, /entry\.processing \? 'Saving…' : 'Save'/);
});
