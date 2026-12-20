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

test('rounds are a table with Open per row', () => {
    assert.match(page, /<th class="px-2 py-2 font-medium">Deliver to<\/th>/);
    assert.match(page, />Open<\/ActionLink/);
    assert.match(page, /open: 'No open quote rounds\.'/);
    assert.match(page, /v-if="rfqs\.rounds\.lastPage > 1"/);
});
