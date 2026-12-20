import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/StockValue.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

// Page 47 (owner pick C, 8 Dec 2026).
test('Stock value is a tab of the Sales & cost hub; the Related card is gone', () => {
    // Menu 6 (owner, 15 Dec 2026): Stock value, Medicine sales and Not moving moved to the Sales & cost hub.
    assert.match(flat, /<PageHeader title="Reports"/);
    assert.doesNotMatch(flat, /<InventoryHubLinks/);
    assert.match(flat, /<InventoryHubTabs hub="sales" current="value" \/>/);
    assert.doesNotMatch(page, /relatedLinks|valuation-related|>Related</);
});
