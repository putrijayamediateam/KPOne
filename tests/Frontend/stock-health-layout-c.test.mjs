import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/StockHealth.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

// Page 45 (owner pick C, 8 Dec 2026).
test('Stock health is a tab of the Sales & cost hub with the hub links in the header', () => {
    // Menu 6 (owner, 15 Dec 2026): Stock value, Medicine sales and Not moving moved to the Sales & cost hub.
    assert.match(
        flat,
        /<PageHeader title="Reports" :description="health\.branchName">/,
    );
    assert.doesNotMatch(flat, /<InventoryHubLinks/);
    assert.match(flat, /<InventoryHubTabs hub="sales" current="health" \/>/);
    assert.doesNotMatch(page, /BackLink|>Related</);
});

test('the blue card holds the group tabs with counts and the period', () => {
    assert.match(page, /data-testid="stock-health-hero"/);
    assert.match(
        page,
        // Prototype parity (owner, 18 Dec 2026): a grey band in place of the blue hero.
        /bg-muted\/60/,
    );
    // Page 45 (owner pick B, 9 Dec 2026, assertion change approved): pill tabs with blue counts replace the tiles.
    assert.match(flat, /count: props\.health\.summary\.noUse/);
    assert.match(flat, /label: 'Too much on hand'/);
    assert.doesNotMatch(page, /ring-foreground/);
    const hero = page.slice(
        page.indexOf('data-testid="stock-health-hero"'),
        page.indexOf('role="search"'),
    );
    assert.match(hero, /data-testid="stock-health-period"/);
});

test('the explanation opens on request, rows are one plain line and the next steps sit beside them', () => {
    assert.match(flat, /:aria-expanded="helpOpen"/);
    assert.match(flat, /v-show="helpOpen"/);
    assert.doesNotMatch(page, /uppercase|tracking-\[/);
    assert.match(page, /truncate font-medium max-lg:whitespace-normal/);
    assert.match(flat, /class="font-medium text-warning" data-testid="no-use"/);
    assert.match(flat, />Count<\/ActionLink/);
    assert.match(flat, />Offer to a branch<\/ActionLink/);
    assert.doesNotMatch(page, /openKey/);
});
