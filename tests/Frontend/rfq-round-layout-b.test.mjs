import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/Inventory/RfqRound.vue', import.meta.url),
    'utf8',
);

// Page 63 (owner pick B, 9 Dec 2026).
test('a blue card holds the round facts, including how many quotes are in', () => {
    assert.match(
        page,
        /rgba\(0,122,255,0\.16\)[\s\S]{0,300}data-testid="rfq-round-facts"/,
    );

    for (const label of ['Deliver to', 'Please quote by', 'Quotes in']) {
        assert.match(page, new RegExp(`>\\s*${label}\\s*</dt>`));
    }

    assert.match(page, /data-testid="rfq-quotes-in"/);
    assert.match(page, /props\.rfq\.rfqs\.filter\(\(r\) => r\.quote\)\.length/);
});

test('the comparison is a soft card and each supplier has one row of actions', () => {
    assert.doesNotMatch(page, /rounded-\[14px\] border bg-card/);
    assert.match(
        page,
        /<div class="flex flex-wrap items-center gap-2">\s*<ActionLink\s+:href="`\/inventory\/rfqs\/\$\{r\.publicId\}\/print`"/,
    );
    assert.match(
        page,
        /class="min-h-11 rounded-full px-\[22px\] font-semibold lg:min-h-9"\s+data-testid="rfq-convert"/,
    );
});
