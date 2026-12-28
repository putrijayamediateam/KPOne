import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/Inventory/Rfqs.vue', import.meta.url),
    'utf8',
);

// UI parity (owner, 18 Dec 2026): the prototype's "Quotations (RFQ)" card; "+ Request quotes" sits in the card.
test('+ Request quotes sits in the Quotations card header', () => {
    assert.match(
        page,
        /<h2 class="text-base font-bold">Quotations \(RFQ\)<\/h2>[\s\S]{0,400}<Button[\s\S]{0,300}data-testid="rfq-start"/,
    );
    assert.doesNotMatch(page, /<InventoryHubLinks/);
    assert.match(
        page,
        /<InventoryHubTabs hub="purchasing" current="reorder" sub="rfqs" \/>/,
    );
});

test('a small status switch chooses the list', () => {
    assert.match(page, /data-testid="rfq-table"[\s\S]*?data-testid="rfq-tile"/);
    assert.match(page, /:aria-pressed="rfqs\.tab === tile\.value"/);
    assert.match(page, /@click="visit\(\{ tab: tile\.value \}\)"/);
    assert.doesNotMatch(page, /<OperationalTabs/);
    assert.doesNotMatch(page, /data-testid="rfq-hero"/);
});

// Inventory page 6 (owner, 22 Dec 2026): one row per supplier with Price and row actions, as in the prototype.
test('rounds are a table with one row per supplier', () => {
    assert.match(page, /<th class="px-2 py-2 font-medium">Supplier<\/th>/);
    assert.match(page, /<th class="px-2 py-2 font-medium">Price<\/th>/);
    assert.match(page, /data-testid="rfq-supplier-row"/);
    assert.match(page, /'Change quote'[\s\S]{0,80}'Enter quote'/);
    assert.match(page, />Choose<\/Link/);
    // Pick C (23 Dec 2026): Details shows the round's facts; no Open button.
    assert.match(page, /data-testid="rfq-details-toggle"/);
    assert.match(page, /\['Deliver to', round\.location\]/);
    assert.match(page, /open: 'No open quote rounds\.'/);
    assert.match(page, /v-if="rfqs\.rounds\.lastPage > 1"/);
});
