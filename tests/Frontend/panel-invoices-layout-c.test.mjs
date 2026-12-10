import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 8 Dec 2026, page 111 Panel invoices, layout C (owner pick): hub header and tabs, one filter
// card with More filters folded away, a blue summary card, and a table that fits 1366 without scrolling.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/PanelInvoices/Index.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('Panel invoices sits in the Panel claims hub with no header shortcuts', () => {
    assert.match(flat, /<h1 class="[^"]*" > Panel claims <\/h1>/);
    assert.match(page, /<PanelHubTabs hub="claims" current="invoices" \/>/);
    assert.doesNotMatch(page, /Reverse a Panel payment/);
});

test('extra filters fold behind More filters and open when one is already set', () => {
    assert.match(page, /aria-controls="panel-invoice-more"/);
    assert.match(page, /:aria-expanded="moreOpen"/);
    assert.match(page, /v-show="moreOpen"\s+id="panel-invoice-more"/);
    assert.match(
        page,
        /moreOpen = ref\(\s*\[\s*props\.filters\.timeFrom,\s*props\.filters\.timeTo,\s*props\.filters\.doctor,\s*props\.filters\.visitType,\s*props\.filters\.treatment,?\s*\]\.some\(Boolean\),?\s*\)/,
    );
});

test('the summary sits in the blue card and the table has no forced width', () => {
    assert.match(page, /data-testid="panel-invoice-hero"/);
    assert.match(page, /rgba\(0,122,255,0\.16\)/);
    assert.match(page, /data-testid="panel-invoice-summary"/);
    assert.doesNotMatch(page, /min-w-\[\d+px\]/);
    assert.match(flat, /<th[^>]*>Invoice · visit<\/th>/);
    assert.match(flat, /<th[^>]*>Doctor · type<\/th>/);
});

// Page review 111 (owner, 9 Dec 2026): opened from Reports the page shows the Reports tabs, otherwise the Panel
// claims tabs; never both. `via` (not `from`, which is the visit date filter) rides along on every visit.
test('one tab bar at a time: Reports tabs when opened from Reports, else the Panel claims tabs', () => {
    assert.match(
        flat,
        /<template v-if="viaReports"> <header>[\s\S]*?> Reports <\/h1>[\s\S]*?<ReportNav \/> <\/template> <template v-else>[\s\S]*?<PanelHubTabs hub="claims" current="invoices" \/> <\/template>/,
    );
    assert.match(page, /\.get\('via'\) ===\s*'reports'/);
    assert.match(page, /via: viaReports\.value \? 'reports' : undefined,/);
    assert.match(
        page,
        /router\.get\('\/panel-invoices', viaReports\.value \? \{ via: 'reports' \} : \{\}\)/,
    );
});
