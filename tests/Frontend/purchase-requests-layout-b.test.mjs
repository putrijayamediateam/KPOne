import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/PurchaseRequests.vue',
        import.meta.url,
    ),
    'utf8',
);

// Page 60 (owner pick B, 9 Dec 2026).
test('Purchase requests keeps the Purchasing hub header and tab row', () => {
    assert.doesNotMatch(page, /<InventoryHubLinks/);
    assert.match(
        page,
        /<InventoryHubTabs hub="purchasing" current="reorder" sub="requests" \/>/,
    );
});

test('the blue card holds four status tiles that choose the list', () => {
    assert.match(
        page,
        /data-testid="purchase-request-hero"[\s\S]*?data-testid="purchase-request-tile"/,
    );
    assert.match(page, /rgba\(0,122,255,0\.16\)/);
    assert.match(page, /:aria-pressed="requests\.tab === tile\.value"/);
    assert.match(page, /@click="visit\(\{ tab: tile\.value \}\)"/);
    assert.doesNotMatch(page, /<OperationalTabs/);
});

test('the page note sits behind About this page', () => {
    assert.match(page, /:aria-expanded="aboutOpen"/);
    assert.match(
        page,
        /v-show="aboutOpen"[\s\S]{0,240}data-testid="hub-page-note"/,
    );
});

test('rows are one line at 1366 with a labelled Order or supplier column', () => {
    assert.match(page, /lg:grid-cols-\[32px_minmax\(140px,1\.1fr\)/);
    assert.match(page, /<span>Order or supplier<\/span>/);
    assert.match(page, />Preferred:</);
    assert.match(page, /<EmptyState/);
    assert.match(page, /v-if="requests\.requests\.lastPage > 1"/);
});

test('dialog boxes are tints, not borders', () => {
    assert.doesNotMatch(page, /rounded-\[14px\] border bg-card p-4/);
    assert.doesNotMatch(page, /border border-input p-2 text-sm/);
    // Owner, 28 Dec 2026: reasons are the shared pop-up's chips (app.css .confirm-card).
    assert.match(page, /<OperationalConfirmDialog[\s\S]*type="radio"/);
});
