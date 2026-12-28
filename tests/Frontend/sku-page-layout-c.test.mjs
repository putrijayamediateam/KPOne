import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Owner pick B, 28 Dec 2026 (replaces page review 53 layout C): one SKU table for the SKUs page and the All SKUs pop-up,
// and Edit SKU is a pop-up.
const page = readFileSync(
    new URL('../../resources/js/pages/Inventory/Skus.vue', import.meta.url),
    'utf8',
);

// STK-66 (owner pick A, 15 Dec 2026): SKUs is the Stock hub's Masterlist tab.
test('the SKUs page uses the Stock hub header and tab row, with no back link', () => {
    assert.match(page, /title="Product & service"/);
    assert.doesNotMatch(page, /<InventoryHubLinks/);
    assert.match(page, /<InventoryHubTabs hub="stock" current="skus" \/>/);
    assert.doesNotMatch(page, /BackLink/);
});

const table = readFileSync(
    new URL(
        '../../resources/js/components/inventory/SkuListTable.vue',
        import.meta.url,
    ),
    'utf8',
);
const dialog = readFileSync(
    new URL(
        '../../resources/js/components/inventory/SkuEditDialog.vue',
        import.meta.url,
    ),
    'utf8',
);
const all = readFileSync(
    new URL(
        '../../resources/js/components/inventory/AllSkusDialog.vue',
        import.meta.url,
    ),
    'utf8',
);

test('the list has four sliding pills with counts, a search and pages', () => {
    assert.match(table, /role="group"[\s\S]*data-testid="sku-status-tabs"/);
    assert.match(table, /<SlidingPill \/>/);
    assert.match(table, /\{\{ skus\.counts\[pill\.key\] \}\}/);
    assert.match(table, /key: 'no_barcode', label: 'No barcode'/);
    assert.match(table, /role="search"/);
    assert.match(table, /v-if="skus\.lastPage > 1"/);
});

test('a SKU row opens its edit form from anywhere, for a manager only', () => {
    assert.match(
        table,
        /import \{ openRow \} from '@\/composables\/useRowLink';/,
    );
    assert.match(table, /@click="openEdit\(\$event, sku\)"/);
    assert.match(table, /if \(props\.skus\.canManage\)/);
    assert.match(table, /:aria-label="`Edit \$\{sku\.skuCode\}`"/);
});

test('the page and the All SKUs pop-up share the table and the Edit SKU pop-up', () => {
    for (const source of [page, all]) {
        assert.match(source, /<SkuListTable/);
        assert.match(source, /<SkuEditDialog/);
    }

    assert.match(all, /from="product"/);
    // A form being typed in is never overwritten by a refresh of the same SKU.
    assert.match(dialog, /\(\) => props\.sku\?\.publicId,/);
});
