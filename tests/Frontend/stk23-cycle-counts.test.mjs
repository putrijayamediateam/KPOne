import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/GovernedStock.vue',
        import.meta.url,
    ),
    'utf8',
);

test('the count page lists counts due by class and starts a count', () => {
    assert.match(page, /data-testid="counts-due"/);
    // UI parity (owner, 20 Dec 2026): "Counts due" is the prototype card by class; the item list below is renamed.
    assert.match(page, />Counts due</);
    assert.match(
        page,
        /Items due, one by one \(\{\{ stock\.cycle\.total \}\}\)/,
    );
    // CL3: the narrower side column wraps the same sentence differently.
    assert.match(page, /controlled\s+medicines\s+are\s+always\s+A\./);
    assert.match(page, /'\/inventory\/counts\/cycle'/);
    assert.match(page, /retry_key: crypto\.randomUUID\(\)/);
    assert.match(page, /'Never counted'/);
});

test('blind counts show no expected quantity or on hand while counting', () => {
    assert.match(page, /<p v-if="row\.blind" data-testid="blind-count">/);
    assert.match(page, /row\.quantity !== undefined/);
    assert.match(page, /the expected quantity is not shown/);
});

test('design round 2: ten rows, phone row pattern, overdue tones in words', () => {
    assert.match(page, /const dueCap = 10;/);
    assert.match(page, /Showing \{\{ visibleCycleRows\.length \}\} of/);
    assert.match(page, /row\.overdueDays >= 30/);
    assert.match(page, /'font-medium text-destructive'/);
    assert.match(
        page,
        // CL3 (owner-approved layout change, 28 Nov): Start count is a pill, full width in the side column; only the
        // first (most overdue) row is filled, the rest are outline (Daniel, following the Registration rule).
        /min-h-11 w-full rounded-full px-3 text-\[12\.5px\] font-medium disabled:opacity-40 sm:w-auto lg:min-h-\[30px\] xl:w-full/,
    );
    assert.match(
        page,
        /index === 0\s*\?\s*'bg-primary text-primary-foreground'\s*:\s*'border border-input hover:bg-accent'/,
    );
    // Owner, 9 Dec 2026 (page review 54): the underlined "Evidence history" text button became a clock icon button,
    // and a click anywhere on the case row opens the history.
    assert.match(page, /aria-label="Evidence history"/);
    assert.match(page, /@click="openHistory\(\$event, row\)"/);
});

test('STK-23: never counted is amber, red only from 30 days overdue, with a legend', () => {
    assert.match(page, /row\.overdueDays !== null && row\.overdueDays >= 30/);
    assert.match(
        page,
        /Amber:\s+due\s+or\s+up\s+to\s+29\s+days\s+overdue\.\s+Red:\s+30\s+days\s+or\s+more\./,
    );
});
