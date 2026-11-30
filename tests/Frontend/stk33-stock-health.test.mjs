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

test('STK-33: the page explains each measure and says there are no money figures', () => {
    assert.match(
        page,
        // CL3: the side card wraps the same sentences at a different width.
        /<strong>Days on hand<\/strong> is\s+the\s+usable\s+stock\s+now\s+÷\s+the\s+average\s+use\s+a\s+day\./,
    );
    assert.match(
        page,
        /<strong>Turnover<\/strong>\s+is\s+used\s+÷\s+the\s+average\s+stock\s+held\./,
    );
    assert.match(
        page,
        /No money figures: stock value waits for the clinic's\s+cost\s+policy\./,
    );
    assert.doesNotMatch(page, /formatRinggit|RM /);
});

test('STK-33: it only reads, with a period choice and no form that writes', () => {
    assert.match(page, /router\.get\(\s+'\/inventory\/stock-health'/);
    assert.doesNotMatch(page, /router\.(post|put|patch|delete)|useForm/);
    assert.match(page, /v-for="period in health\.periods"/);
    assert.match(page, /No use in this period/);
});

test('STK-33: the Inventory page links to Stock health', () => {
    assert.match(
        index,
        /href="\/inventory\/stock-health"[\s\S]*?>Stock health<\/ActionLink/,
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

    for (const label of ['Used', 'Turnover']) {
        assert.match(
            page,
            new RegExp(`lg:sr-only"\\s*>\\s*${label}\\s*</dt>`),
            label,
        );
    }

    assert.doesNotMatch(page, /On hand \(usable\)/);
    assert.match(page, /longest\s+on\s+hand\s+first;/);
    // CL3: the period is a row of buttons, as in the demo; each one applies at once.
    assert.match(page, /@click="choosePeriod\(period\)"/);
    assert.match(
        page,
        /const choosePeriod = \(period: number\) => \{\s*days\.value = period;\s*visit\(\);\s*\};/,
    );
    assert.doesNotMatch(page, />Show<\/Button/);
    assert.match(page, /class="grid grid-cols-3 gap-2 sm:gap-3"/);
});

test('STK-33 (Daniel): on phones the four measures sit two by two', () => {
    // CL3 (owner-approved layout change, 28 Nov): on hand and usable moved to the row's second line, so the four
    // measures fill a two-column grid on a phone and the demo's five columns from lg.
    assert.match(
        page,
        /grid grid-cols-2[^"]*lg:grid-cols-\[minmax\(200px,2fr\)_90px_130px_90px_minmax\(140px,1fr\)\]/,
    );
    assert.match(page, /lg:sr-only"\s*>\s*Expiry loss\s*<\/dt>/);
});
