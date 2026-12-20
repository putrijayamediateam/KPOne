import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('Treatment room use opens the record view searched for the item, not past entries', () => {
    assert.match(
        read('resources/js/components/inventory/LiveStockTable.vue'),
        /\/inventory\/treatment-usage\?view=stock&stock_q=/,
    );
    const update = read('resources/js/pages/Inventory/UpdateStock.vue');
    assert.match(update, /query\.set\('view', 'stock'\)/);
    assert.match(update, /query\.set\('stock_q', text\)/);
});

// Owner, 21 Dec 2026 (card A): the prototype's Other branches report shows no other branch's stock figure at all.
test('Other branches shows no stock figure of another branch', () => {
    assert.doesNotMatch(
        read('resources/js/pages/Inventory/BranchReplenishment.vue'),
        /to\.onHand|onHand:/,
    );
});

test('inventory actions are buttons, not text links', () => {
    for (const [path, text] of [
        ['resources/js/pages/Inventory/SupplierInvoices.vue', 'Undo paid'],
        ['resources/js/pages/Inventory/GovernedStock.vue', 'See all'],
        ['resources/js/pages/Inventory/Index.vue', 'Clear all'],
    ]) {
        const buttons = [
            ...read(path).matchAll(/<button\b[^>]*>\s*([^<]*?)\s*<\/button>/g),
        ].filter((match) => match[1] === text);
        assert.ok(buttons.length > 0, `${path} ${text}`);

        for (const [button] of buttons) {
            assert.match(
                button,
                /rounded-full border border-input/,
                `${path} ${text}`,
            );
            assert.doesNotMatch(button, /hover:underline/, `${path} ${text}`);
        }
    }
});
