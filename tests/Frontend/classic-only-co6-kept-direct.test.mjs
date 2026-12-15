import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Classic only, CO-6: the Classic half of stk28-stock-value.test.mjs ('Classic and the new layout show the same report
// from the same props'), kept when the V2 Stock value page was removed. Assertions copied unchanged; the V2 registry
// and props-equality lines are dropped.
const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const classic = read('resources/js/pages/Inventory/StockValue.vue');

test('STK-28: the Classic Stock value page keeps its report route, journal download, banner, tabs and page size', () => {
    // Classic no longer asks the Director to turn on the new layout.
    assert.doesNotMatch(classic, /\/spaces\/preference|Turn on the new layout/);
    // CSV downloads, second batch (owner, 15 Dec 2026): the page also learns whether to offer its CSV.
    assert.match(
        classic,
        /defineProps<\{ report: Report; canDownload\?: boolean \}>\(\)/,
    );
    assert.match(classic, /router\.get\(\s*'\/inventory\/stock-value'/);
    assert.equal(
        (classic.match(/\/inventory\/stock-value\/journal/g) ?? []).length,
        1,
    );
    // The banner shows once, above the summary (REL-STK, Daniel).
    const classicTemplate = classic.slice(classic.indexOf('<template>'));
    assert.ok(
        (classicTemplate.match(/\{\{ report\.banner \}\}/g) ?? []).length === 1,
    );
    assert.ok(
        classicTemplate.indexOf('valuation-banner') <
            classicTemplate.indexOf('valuation-summary'),
    );

    // The same four tabs and 25 rows a page; nothing exported beyond the CSV.
    for (const label of [
        'Stock value',
        'Cost and margin',
        'Losses',
        'How this is counted',
    ]) {
        assert.match(classic, new RegExp(`label: '${label}'`));
    }

    assert.match(classic, /const PAGE_SIZE = 25;/);
    assert.doesNotMatch(classic, /\.xlsx|\.pdf/i);
    // The Stock value page keeps its quantity wording from the shared Classic library (CO-3).
    assert.match(classic, /from '@\/lib\/inventory-words'/);
});

// Direct Classic pins for logic that was pinned only through equality with the deleted V2 copies (Nadiah's review).
// Every string below is read from the Classic file today.
test('Classic Inventory home keeps its route, query keys, tab and filter navigation and hold label rule', () => {
    const home = read('resources/js/pages/Inventory/Index.vue');
    const flat = home.replace(/\s+/g, ' ');

    // Page 44 (owner, 8 Dec 2026): the register's guard moved with its link into the hub tabs.
    assert.ok(
        read('resources/js/lib/inventory-hubs.ts').includes(
            "'inventory.controlled_register.view.branch'",
        ),
    );
    // Menu 7 (owner, 15 Dec 2026): on Activity the same filters stay on /inventory/activity.
    assert.match(
        flat,
        /router\.get\( onActivity\.value \? '\/inventory\/activity' : '\/inventory', \{ tab: onActivity\.value \? undefined : props\.inventory\.tab,/,
    );
    const query = flat.slice(flat.indexOf('router.get( onActivity.value'));
    let at = 0;

    for (const key of [
        'tab',
        'search',
        'location',
        'status',
        'movement_type',
        'date_from',
        'date_to',
        'batch',
    ]) {
        const next = query.indexOf(`${key}:`, at);
        assert.ok(
            next > at || (at === 0 && next >= 0),
            `query key ${key} in order`,
        );
        at = next;
    }

    assert.ok(flat.includes('preserveState: true, replace: true,'));
    // Menu 8 (owner, 15 Dec 2026): the section pills are gone, so the page no longer changes tab itself.
    assert.doesNotMatch(home, /changeTab/);
    assert.ok(home.includes('const applyFilters = () => visit({ page: 1 });'));
    // STK-66b (owner, 15 Dec 2026): one stock table, so the hold label rule lives in one function the table calls.
    assert.equal((home.match(/formatInventoryHoldLabel\(/g) ?? []).length, 1);
    assert.match(home, /:hold-label="holdLabel"/);
});

test('Classic Inventory pages keep their routes', () => {
    for (const [file, pieces] of [
        [
            'resources/js/pages/Inventory/SupplierInvoices.vue',
            [
                "'/inventory/supplier-invoices'",
                '`/inventory/supplier-invoices/${invoice.publicId}/${decision.kind}`',
            ],
        ],
        [
            'resources/js/pages/Inventory/SupplierReturns.vue',
            [
                "'/inventory/supplier-returns'",
                "'/inventory/supplier-return-groups'",
            ],
        ],
        [
            'resources/js/pages/Inventory/Recalls.vue',
            ["'/inventory/recalls'", '`/inventory/recalls/batches?sku='],
        ],
        [
            'resources/js/pages/Inventory/OpeningImport.vue',
            [
                "'/inventory/opening-import/check'",
                "'/inventory/opening-import'",
            ],
        ],
        [
            'resources/js/pages/Inventory/PurchaseRequests.vue',
            [
                "'/inventory/purchase-requests'",
                '`/inventory/purchase-requests/${request.publicId}/convert`',
                '`/inventory/purchase-requests/${request.publicId}/reject`',
                '`/inventory/purchase-requests/${request.publicId}/withdraw`',
                'onMounted(',
            ],
        ],
        [
            'resources/js/components/inventory/InventoryOperationsPanel.vue',
            ['watch(() => [reorder.location, reorder.sku], loadReorderLevel);'],
        ],
        [
            'resources/js/components/inventory/InventoryReferenceDataPanel.vue',
            [
                "'/inventory/opening-balances'",
                "'/inventory-references/items'",
                "'/inventory-references/skus'",
                "'/inventory-references/locations'",
                "'/inventory-references/batches'",
                "'/inventory-references/mappings'",
            ],
        ],
    ]) {
        const source = read(file);

        for (const piece of pieces) {
            assert.ok(source.includes(piece), `${file}: ${piece}`);
        }
    }
});

test('Classic Stock value keeps its journal month rule, day limit, refusal wording and required dates', () => {
    assert.ok(
        classic.includes(
            'if (!/^\\d{4}-\\d{2}-01$/.test(f) || f.slice(0, 7) !== t.slice(0, 7)) {',
        ),
    );
    assert.ok(
        classic.includes(
            '`Choose ${props.report.filters.maxDays} days or fewer.`',
        ),
    );
    assert.ok(
        classic.includes(
            "'The journal summary could not be prepared. Try again.'",
        ),
    );
    assert.ok((classic.match(/^\s+required$/gm) ?? []).length >= 2);
    assert.match(classic, /<template v-if="journalMonth">/);
});
