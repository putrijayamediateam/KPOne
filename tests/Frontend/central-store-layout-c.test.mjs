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
test('Central store is a tab of the Purchasing hub', () => {
    assert.match(page, /<PageHeader title="Purchasing">/);
    assert.match(
        page,
        /<InventoryHubTabs hub="purchasing" current="central" \/>/,
    );
    assert.doesNotMatch(page, /BackLink/);
});

test('the blue card holds the request day and one tile per branch', () => {
    assert.match(
        page,
        /data-testid="central-store-hero"[\s\S]*?central-store-request-day[\s\S]*?central-store-week-card/,
    );
    assert.match(page, /rgba\(0,122,255,0\.16\)/);
});

test('pill tabs, notes behind About, one empty message, pager only past one page', () => {
    assert.match(page, /variant="pill"/);
    assert.match(page, /:aria-expanded="aboutOpen"/);
    assert.match(page, /stay on the Transfers tab of the Inventory page/);
    assert.match(
        page,
        /v-if="store\.filters\.tab === 'store' && store\.stores\.length"/,
    );
    assert.match(page, /v-if="store\.storeStock\.lastPage > 1"/);
    assert.match(page, /v-if="store\.branchStock\.lastPage > 1"/);
});
