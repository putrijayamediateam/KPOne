// Classic only, CO-6: the Classic half of v2-inventory-requests.test.mjs, kept when its V2 page was removed: every statement that
// read a deleted V2 file was removed and the remaining assertions are unchanged; tests are retitled for Classic.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const classicPanel = read(
    'resources/js/components/inventory/InventoryOperationsPanel.vue',
);
const classicReceipt = read(
    'resources/js/components/inventory/TransferReceiptForm.vue',
);
const classicDifferences = read(
    'resources/js/components/inventory/TransferDifferences.vue',
);

test('2b: Classic Inventory operations keep their requests section', () => {
    for (const source of [classicPanel, classicReceipt, classicDifferences]) {
        assert.ok(!source.includes('inventory-v2'));
        assert.ok(!source.includes('components/v2/'));
    }

    assert.doesNotMatch(classicPanel, /hideRequests/);
    assert.match(
        classicPanel,
        // UI parity (owner, 19 Dec 2026): On the way shows the prototype's heading; the panel keeps this one elsewhere.
        /data-testid="transfer-layout"[\s\S]{0,600}<h3\s+v-else\s+class="col-span-full text-\[17px\] font-semibold tracking-tight"\s*>\s*Stock requests and transfers\s*<\/h3>/,
    );
    assert.ok(
        !read('resources/js/pages/Inventory/Index.vue').includes(
            'hide-requests',
        ),
    );
});

test('2b: Classic quantity words', () => {
    const words = read('resources/js/lib/inventory-words.ts');
    assert.match(words, /trimQuantity\(String\(value \?\? '0'\)\)/);
});
