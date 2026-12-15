import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const panel = readFileSync(
    new URL(
        '../../resources/js/components/inventory/InventoryOperationsPanel.vue',
        import.meta.url,
    ),
    'utf8',
);

test('legacy stock controls, handlers and history boxes are absent while governed links remain', () => {
    assert.doesNotMatch(
        panel,
        /confirmAdjustment|confirmStocktakeTransition|createStocktake|transitionStocktake|adjustmentIdentity|physicalCounts/,
    );
    assert.doesNotMatch(panel, /inventory\/stocktakes|inventory\/adjustments/);
    // STK-66b (owner, 15 Dec 2026): the read-only legacy Stocktake and Manual adjustment boxes are gone; counts and
    // write-offs are reached from each medicine's Update stock menu on Live stock.
    assert.doesNotMatch(
        panel,
        /Legacy stocktake|operations\.stocktakes|operations\.adjustments/,
    );
    const live = readFileSync(
        new URL(
            '../../resources/js/components/inventory/LiveStockTable.vue',
            import.meta.url,
        ),
        'utf8',
    );

    for (const destination of ['counts', 'writeoffs']) {
        assert.match(
            live,
            new RegExp(`:href="\`/inventory/${destination}\\?q=`),
        );
    }

    assert.equal((panel.match(/min-h-11/g) ?? []).length >= 2, true);

    for (const retained of [
        'saveReorder',
        'receivePurchaseOrder',
        'dispatchStockRequest',
    ]) {
        assert.ok(panel.includes(retained), retained);
    }
});
