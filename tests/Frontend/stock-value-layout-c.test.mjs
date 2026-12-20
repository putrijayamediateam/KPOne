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

test('the blue card holds the period, the journal download, the policy line and the five figures, in that order', () => {
    const hero = page.slice(
        page.indexOf('data-testid="valuation-hero"'),
        // Page 47 (owner pick B, 9 Dec 2026, assertion change approved): the filters moved into the blue card, so the
        // card now ends where the report sections begin.
        page.indexOf('label="Report sections"'),
    );
    assert.match(
        page,
        // Prototype parity (owner, 18 Dec 2026): a grey band in place of the blue hero.
        /bg-muted\/60/,
    );
    const order = [
        'valuation-period-shortcuts',
        'journal-button',
        'valuation-banner',
        'valuation-summary',
    ].map((id) => hero.indexOf(id));
    assert.ok(order.every((at, i) => at > (i === 0 ? -1 : order[i - 1])));
    assert.doesNotMatch(page, /rounded-\[26px\]|rounded-\[18px\]|#fff4dc/);
});

test('report sections use the pill tabs (solid blue counts) and the branch is a rounded select', () => {
    assert.match(flat, /label="Report sections" variant="pill"/);
    assert.match(flat, /class="h-11 rounded-full border border-input/);
});

// Owner, 9 Dec 2026 (pick B): one tab row, the one the page was opened from.
test('Stock value shows the Reports tabs when opened from Reports, otherwise the Sales & cost tabs', () => {
    const source = readFileSync(
        new URL(
            '../../resources/js/pages/Inventory/StockValue.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(source, /\.get\('via'\) ===\s+'reports'/);
    assert.match(
        source,
        /<template v-if="viaReports">\s*<PageHeader title="Reports"[^>]*\/>\s*<ReportNav \/>\s*<\/template>\s*<template v-else>/,
    );
    assert.match(
        source,
        /<InventoryHubTabs hub="sales" current="value" \/>\s*<\/template>/,
    );
    assert.match(source, /via: viaReports\.value \? 'reports' : undefined,/);
    assert.equal((source.match(/<ReportNav/g) ?? []).length, 1);
});

// Owner, 9 Dec 2026: the journal download button is blue, like Run report on Branch reports.
test('Stock value journal download button is the normal blue button', () => {
    const source = readFileSync(
        new URL(
            '../../resources/js/pages/Inventory/StockValue.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(
        source,
        /rounded-full bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary\/90/,
    );
    assert.doesNotMatch(source, /bg-foreground[^"']*text-background/);
});
