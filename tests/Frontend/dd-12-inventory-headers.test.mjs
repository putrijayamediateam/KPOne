import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const template = (source) => source.slice(source.indexOf('<template>'));

// DD-12 and DD-19 (design guide sections 4 and 15): no links above the page title, one style, and no second
// "Return to workspace" beside the header's own button.
test('the Inventory page opens with its header, then one row of task links', () => {
    const page = template(read('resources/js/pages/Inventory/Index.vue'));
    assert.ok(
        page.indexOf('<PageHeader') < page.indexOf('href="/inventory/counts"'),
    );
    assert.doesNotMatch(page, /Return to [Ww]orkspace/);
    assert.match(
        page,
        /<nav aria-label="Inventory tasks" class="kp-control-group">/,
    );
    const links = [
        ...page.matchAll(
            /<ActionLink\s+href="(\/inventory\/[a-z-]+)"\s+variant="outline"/g,
        ),
    ].map((match) => match[1]);
    // DD-75: the same 16 links, grouped, in the same order; Stock value (Director only) closes Reports and checks, as in
    // the new layout (owner decision 2026-11-19).
    // STK-44 (owner-approved assertion change): Medicine sales (Director and Finance Officer) follows Stock value.
    // CL3 (owner standing approval 28 Nov, layout only): one copy of the links under the demo's group pills, so the
    // list appears once instead of once for lg and once for the phone disclosures.
    // STK-47 (owner-approved assertion change, 1 Dec 2026): Central store (warehouse holders and the Director) follows
    // Stock other branches need.
    const grouped = [
        '/inventory/counts',
        '/inventory/writeoffs',
        '/inventory/treatment-usage',
        '/inventory/batch-holds',
        '/inventory/recalls',
        '/inventory/controlled-register',
        '/inventory/purchase-requests',
        '/inventory/reorder-suggestions',
        '/inventory/branch-replenishment',
        '/inventory/central-store',
        '/inventory/supplier-invoices',
        '/inventory/supplier-returns',
        '/inventory/supplier-terms',
        '/inventory/skus',
        '/inventory/stock-review',
        '/inventory/stock-health',
        '/inventory/readiness',
        '/inventory/stock-value',
        '/inventory/medicine-sales',
    ];
    assert.deepEqual(links, grouped);
    assert.doesNotMatch(page, /<a\s/);
});

// CL3 (owner standing approval 28 Nov, layout only): one link layout now; the guards and the group counts are unchanged.
test('DD-75: the link layout shows the controlled register only to its viewers, and the group count follows', () => {
    const page = template(read('resources/js/pages/Inventory/Index.vue'));
    const guarded = [
        ...page.matchAll(
            /href="\/inventory\/controlled-register"\s+variant="outline"\s+v-if="canViewControlledRegister"/g,
        ),
    ];
    assert.equal(guarded.length, 1);
    assert.equal(
        [...page.matchAll(/href="\/inventory\/controlled-register"/g)].length,
        1,
    );
    const source = read('resources/js/pages/Inventory/Index.vue');
    assert.match(
        source,
        /label: 'Count and adjust',\s+count: canViewControlledRegister\.value \? 6 : 5,/,
    );
    // STK-47 (owner-approved assertion change, 1 Dec 2026): the count adds the Central store link for its viewers.
    assert.match(
        source,
        /label: 'Orders and suppliers',\s+count: props\.canViewCentralStore \? 8 : 7,/,
    );
    assert.equal(
        [
            ...page.matchAll(
                /href="\/inventory\/central-store"\s+variant="outline"\s+v-if="canViewCentralStore"/g,
            ),
        ].length,
        1,
    );
    assert.match(
        source,
        /label: 'Reports and checks',\s+count: reportsCount\.value/,
    );
    // STK-44 (owner-approved assertion change): the count adds the Medicine sales link for its holders.
    assert.match(
        read('resources/js/pages/Inventory/Index.vue'),
        /const reportsCount = computed\(\s*\(\) =>\s*3 \+\s*\(props\.referenceData\.canViewStockValue \? 1 : 0\) \+\s*\(props\.referenceData\.canViewMedicineSales \? 1 : 0\),\s*\);/,
    );
    assert.equal(
        [
            ...page.matchAll(
                /href="\/inventory\/stock-value"\s+variant="outline"\s+v-if="referenceData\.canViewStockValue"/g,
            ),
        ].length,
        1,
    );
    assert.equal(
        [...page.matchAll(/href="\/inventory\/stock-value"/g)].length,
        1,
    );
    assert.match(page, /role="group"\s+aria-label="Inventory task groups"/);
    assert.match(page, /:aria-pressed="taskGroup === group\.key"/);

    for (const key of ['views', 'count', 'orders', 'reports']) {
        assert.match(page, new RegExp(`v-show="taskGroup === '${key}'"`));
    }
});

test('every governed Inventory page uses the page header with one small back link', () => {
    for (const name of [
        'GovernedStock',
        'SupplierReturns',
        'TreatmentUsage',
        'StockReview',
        'BatchHolds',
        'Readiness',
    ]) {
        const page = template(read(`resources/js/pages/Inventory/${name}.vue`));
        assert.match(page, /<PageHeader/, name);
        assert.doesNotMatch(page, /<h1/, name);
        // Design review (Daniel): the back link sits alone above the title; any sibling link goes in a row below.
        assert.ok(
            page.indexOf('href="/inventory"') < page.indexOf('<PageHeader'),
            name,
        );
        assert.doesNotMatch(page, /<template #actions>/, name);
        // Owner, 29 Nov 2026: the one shared BackLink pill replaces the ghost ActionLink.
        assert.match(
            page,
            /<BackLink href="\/inventory" label="Inventory" \/>/,
            name,
        );
        assert.doesNotMatch(page, /<nav class="flex flex-wrap gap-4">/, name);
    }
});

test('Stock count and Write-off link to each other in a row below the header', () => {
    const page = template(
        read('resources/js/pages/Inventory/GovernedStock.vue'),
    );
    const header = page.indexOf('<PageHeader');
    const row = page.indexOf(
        '<nav aria-label="Other stock control" class="kp-control-group">',
    );
    assert.ok(header > -1 && row > header);
    assert.match(
        page,
        /stock\.mode === 'count'\s+\? '\/inventory\/writeoffs'\s+: '\/inventory\/counts'/,
    );
});

test('the Inventory summary tiles sit in one row at every width, in sentence case', () => {
    const page = template(read('resources/js/pages/Inventory/Index.vue'));
    assert.match(
        page,
        /class="grid grid-cols-3 gap-2 sm:gap-3"\s+aria-label="Inventory summary"/,
    );

    for (const label of [
        'SKUs with stock',
        'Total batches',
        'Expired batches',
    ]) {
        assert.match(page, new RegExp(`>\\s*${label}\\s*</p>`), label);
    }
});
