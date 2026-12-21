import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/CentralStore.vue',
        import.meta.url,
    ),
    'utf8',
);

// Page 50 (owner pick C, 8 Dec 2026).
// Menu 2 (15 Dec 2026): the Central store is a second-row tab of Transfer stock.
test('Central store is a tab of Transfer stock in the Stock movement hub', () => {
    assert.match(page, /<PageHeader title="Inventory" hide-branch>/); // Slice 2 (owner, 18 Dec 2026): the prototype's page title.
    assert.match(
        page,
        // Owner, 19 Dec 2026 (card, option A): Requests from branches and Send to branches are two Central store pills.
        /<InventoryHubTabs\s+hub="movement"\s+current="transfer"\s+:sub="store\.filters\.tab === 'requests' \? 'central' : 'central-send'"\s*\/>/,
    );
    assert.doesNotMatch(page, /BackLink/);
});

test('the filter band holds the request day and one tile per branch', () => {
    assert.match(
        page,
        /data-testid="central-store-hero"[\s\S]*?central-store-request-day[\s\S]*?central-store-week-card/,
    );
    // UI parity (owner, 20 Dec 2026): the prototype's white "Request day" card with Change day.
    assert.match(page, /data-testid="central-store-hero"/);
    assert.match(page, /rounded-\[18px\] bg-card p-\[18px\]/);
    assert.match(page, />Change day</);
});

test('pill tabs, notes behind About, one empty message, pager only past one page', () => {
    // UI parity (owner, 20 Dec 2026): no view pills or About; the Central store column heading opens the store's own stock.
    assert.match(page, /href="\/inventory\/central-store\?tab=store"/);
    assert.match(page, /approve, send or receive it on Transfer stock/);
    assert.match(
        page,
        /v-if="store\.filters\.tab === 'store' && store\.stores\.length"/,
    );
    assert.match(page, /v-if="store\.storeStock\.lastPage > 1"/);
    assert.match(page, /v-if="store\.branchStock\.lastPage > 1"/);
});
