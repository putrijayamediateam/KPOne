import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

// Inventory rebuild, Menu 5 (owner pick B, 15 Dec 2026): branches on the left, history on the right; read only.
test('Stock management is two panes with no layout switch and no form', () => {
    const page = read('resources/js/pages/Inventory/StockManagement.vue');
    assert.match(
        page,
        /lg:grid-cols-\[minmax\(0,0\.9fr\)_minmax\(0,1\.4fr\)\]/,
    );
    assert.match(
        page,
        /<InventoryHubTabs hub="control" current="management" \/>/,
    );

    for (const id of [
        'stock-accuracy',
        'stock-losses',
        'stock-adjustment-history',
    ]) {
        assert.ok(page.includes(`data-testid="${id}"`), id);
    }

    assert.doesNotMatch(page, /stock-management-look|<form|router\.(post|put)/);
});
