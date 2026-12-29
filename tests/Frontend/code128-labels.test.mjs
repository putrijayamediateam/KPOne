// Inventory build, slice 5 (owner, 18 Dec 2026): SKU barcode labels in Code 128 set B.
import assert from 'node:assert/strict';
import test from 'node:test';
import {
    code128Bars,
    code128Encodable,
    code128Widths,
} from '../../resources/js/lib/code128.ts';

test('a code has start B, its symbols, the check symbol and stop, 11 modules each', () => {
    const widths = code128Widths('AB').join('');
    // Start B, "A" (33), "B" (34), check (104 + 33 + 2 * 34) % 103 = 102, stop.
    assert.equal(widths, '211214' + '111323' + '131123' + '411131' + '2331112');

    for (const code of ['AB', 'PCT-500-S12-2712', 'x']) {
        const modules = code128Widths(code).reduce((a, b) => a + b, 0);
        assert.equal(modules, 11 * (code.length + 2) + 13, code);
    }
});

test('only printable ASCII is encoded, and the bars keep a quiet zone', () => {
    assert.equal(code128Encodable('ABC-123'), true);
    assert.equal(code128Encodable(''), false);
    assert.equal(code128Encodable('Ubat é'), false);
    assert.throws(() => code128Widths('é'));
    const { bars, width } = code128Bars('AB');
    assert.equal(bars[0].x, 10);
    assert.equal(width, 10 + 11 * 4 + 13 + 10);
});

test('every stock holder opens Barcode label on the Masterlist; the sticker is 38 x 25 mm, text set safely', async () => {
    const { readFileSync } = await import('node:fs');
    const read = (path) =>
        readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
    const skus = read('resources/js/pages/Inventory/Skus.vue');
    const dialog = read(
        'resources/js/components/inventory/BarcodeLabelDialog.vue',
    );
    // Owner pick B, 28 Dec 2026: on the row for a viewer, inside Edit SKU for a manager.
    assert.match(
        read('resources/js/components/inventory/SkuListTable.vue'),
        /data-testid="sku-barcode-label"/,
    );
    assert.match(
        read('resources/js/components/inventory/SkuEditDialog.vue'),
        />Barcode label<\/Button\s*>/,
    );
    assert.match(skus, /<BarcodeLabelDialog :sku="labelFor"/);
    assert.match(dialog, /const LABEL_WIDTH_MM = 38;/);
    assert.match(dialog, /const LABEL_HEIGHT_MM = 25;/);
    assert.match(dialog, /const MAX_COPIES = 200;/);
    assert.match(dialog, /name\.textContent = /);
    assert.doesNotMatch(dialog, /innerHTML|document\.write/);
});
