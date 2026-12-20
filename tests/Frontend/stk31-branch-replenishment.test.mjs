import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

test('STK-31: a cross-branch request offers each step only at the branch that may take it', () => {
    const source = readFileSync(
        new URL(
            '../../resources/js/lib/inventory-operation-transitions.ts',
            import.meta.url,
        ),
        'utf8',
    );
    const module = { exports: {} };
    runInNewContext(
        ts.transpileModule(source, {
            compilerOptions: {
                module: ts.ModuleKind.CommonJS,
                target: ts.ScriptTarget.ES2022,
            },
        }).outputText,
        { exports: module.exports, module },
    );
    const allowed = module.exports.stockRequestActionAllowed;
    const all = {
        approveRequests: true,
        dispatchTransfers: true,
        receiveTransfers: true,
    };
    const sender = { atRequesting: true, atSource: true, atDestination: false };
    const receiver = {
        atRequesting: false,
        atSource: false,
        atDestination: true,
    };

    assert.equal(allowed('requested', 'decide', all, sender), true);
    assert.equal(allowed('requested', 'decide', all, receiver), false);
    assert.equal(allowed('approved', 'dispatch', all, sender), true);
    assert.equal(allowed('approved', 'dispatch', all, receiver), false);
    assert.equal(allowed('dispatched', 'receive', all, sender), false);
    assert.equal(allowed('dispatched', 'receive', all, receiver), true);
    // Older callers without flags keep the status-and-permission rule.
    assert.equal(allowed('dispatched', 'receive', all), true);

    const panel = readFileSync(
        new URL(
            '../../resources/js/components/inventory/InventoryOperationsPanel.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(panel, /atDestination: row\.atDestination,/);
});
