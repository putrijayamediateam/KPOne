import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/StockReview.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

// Page 46 (owner pick C, 8 Dec 2026).
test('the blue card has four tabs that choose the list, and the choice stays in the URL and after saving', () => {
    assert.match(page, /data-testid="stock-review-hero"/);
    // Page 46 (owner pick B, 9 Dec 2026, assertion change approved): slim pill tabs with blue counts, as on Stock health.
    assert.match(
        flat,
        /<OperationalTabs :model-value="view" :tabs="viewTabs"[^>]*variant="pill"/,
    );
    assert.match(
        flat,
        /v === 'at_risk' \? props\.atRisk\.total : props\.review\.lists\[v\]\.total/,
    );
    assert.match(flat, /v-for="k in kinds" v-show="view === k"/);
    assert.match(flat, /v-show="view === 'at_risk'"/);
    assert.match(flat, /view: view\.value,/);
    assert.match(flat, /preserveState: true/);
    assert.equal((page.match(/preserveState: true/g) ?? []).length, 2);
});

test('rows are one line on desktop with formatted dates, an overdue chip and history in the row menu', () => {
    assert.match(flat, /formatDate\(row\.expiry\)/);
    assert.match(flat, /formatDate\(\s*row\.latest\.reviewBy\s*\)/);
    assert.match(page, /bg-destructive\/10[^"]*text-destructive"/);
    assert.match(flat, /@select="history = row" >Review history \(last 10\)/);
    assert.match(page, /min-w-0 truncate max-lg:whitespace-normal/);
    assert.match(flat, /v-if="review\.lists\[k\]\.lastPage > 1"/);
    assert.doesNotMatch(page, /BackLink|matching items/);
});

test('the note about the page opens on request', () => {
    assert.match(flat, /:aria-expanded="aboutOpen"/);
    assert.match(flat, /v-show="aboutOpen"/);
    assert.match(
        flat,
        /Review evidence only\. Acknowledgements do not change stock/,
    );
});
