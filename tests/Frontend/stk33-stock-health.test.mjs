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
const index = readFileSync(
    new URL('../../resources/js/pages/Inventory/Index.vue', import.meta.url),
    'utf8',
);

test('STK-33: the page explains each measure, shows quantities only and points to Stock value for money', () => {
    assert.match(
        page,
        // CL3: the side card wraps the same sentences at a different width.
        /<strong>Days on hand<\/strong> is\s+the\s+usable\s+stock\s+now\s+÷\s+the\s+average\s+use\s+a\s+day\./,
    );
    assert.match(
        page,
        /<strong>Turnover<\/strong>\s+is\s+used\s+÷\s+the\s+average\s+stock\s+held\./,
    );
    // Page 45 (owner, 8 Dec 2026): the cost policy is approved (25 Nov), so the old "waits for the cost policy"
    // note now points to the Stock value page.
    assert.match(page, /Quantities only\. Money figures are on Stock value\./);
    assert.doesNotMatch(page, /formatRinggit|RM /);
});

test('STK-33: it only reads, with a period choice and no form that writes', () => {
    assert.match(page, /router\.get\(\s+'\/inventory\/stock-health'/);
    assert.doesNotMatch(page, /router\.(post|put|patch|delete)|useForm/);
    assert.match(page, /v-for="period in health\.periods"/);
    // Page 45 (owner pick B, 9 Dec 2026, assertion change approved): a row says "none used in N days".
    assert.match(page, /none used in/);
});

// Page 44 (owner, 8 Dec 2026): Stock health is a tab of the Stock hub.
test('STK-33: the Inventory page links to Stock health', () => {
    assert.match(index, /<InventoryHubTabs hub="stock" current="list" \/>/);
    assert.match(
        readFileSync(
            new URL(
                '../../resources/js/lib/inventory-hubs.ts',
                import.meta.url,
            ),
            'utf8',
        ),
        // STK-66 (owner, 11 Dec 2026): the tab is named Not moving.
        /label: 'Not moving',\s+href: '\/inventory\/stock-health'/,
    );
});

test('STK-33 (Daniel): more than a year, labelled values, sort note and the period applies at once', () => {
    assert.match(
        page,
        /v-else-if="row\.daysOnHand > 365"[\s\S]*?More than 1 year/,
    );
    assert.match(
        page,
        /:title="\s*plural\(\s*row\.daysOnHand,\s*'day',\s*'days',?\s*\)\s*"/,
    );
    // CL3 (owner-approved layout change, 28 Nov): as in the demo, on hand and usable sit, labelled, in the row's
    // second line; the four measures are labelled on a phone and named by the column header from lg.
    // Port to the demo: the second line reads "SKU · location · on hand N", with usable only when it differs.
    assert.match(page, />on hand\s+\{\{/);
    assert.match(page, /· usable\s+\{\{/);

    // Page 45 (owner pick B, 9 Dec 2026, assertion change approved): the measures read as one line a row.
    assert.match(page, /data-testid="stock-health-line"/);
    assert.match(page, /· turnover \{\{ row\.turnover \}\}/);

    assert.doesNotMatch(page, /On hand \(usable\)/);
    assert.match(page, /longest\s+on\s+hand\s+first;/);
    // CL3: the period is a row of buttons, as in the demo; each one applies at once.
    assert.match(page, /@click="choosePeriod\(period\)"/);
    assert.match(
        page,
        /const choosePeriod = \(period: number\) => \{\s*days\.value = period;\s*visit\(\);\s*\};/,
    );
    assert.doesNotMatch(page, />Show<\/Button/);
    // Page 45 (owner pick B, 9 Dec 2026, assertion change approved): the groups are pill tabs.
    assert.match(page, /<OperationalTabs[\s\S]*?variant="pill"/);
});

test('STK-33 (Daniel): each row is one line with its next steps beside it from lg', () => {
    // CL3 (owner-approved layout change, 28 Nov): on hand and usable moved to the row's second line, so the four
    // measures fill a two-column grid on a phone and the demo's five columns from lg.
    // Page 45 (owner pick C, 8 Dec 2026): wider columns so no value wraps at 1366, and an Actions column.
    // Page 45 (owner pick B, 9 Dec 2026, assertion change approved): no columns; the line stacks above its buttons on
    // a phone and sits beside them from lg; expiry loss shows only when stock was lost.
    assert.match(
        page,
        /flex flex-col gap-2[^"]*lg:flex-row lg:items-center lg:justify-between/,
    );
    assert.match(page, /expired \(\{\{ row\.expiryLossPercent \}\}%\)/);
});
