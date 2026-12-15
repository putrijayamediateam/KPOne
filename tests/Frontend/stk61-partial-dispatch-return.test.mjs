import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const module = { exports: {} };
runInNewContext(
    ts.transpileModule(read('resources/js/lib/partial-dispatch.ts'), {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    }).outputText,
    { exports: module.exports, module },
);
const h = module.exports;
const plain = (value) => JSON.parse(JSON.stringify(value));
const plainPayload = (...args) => plain(h.dispatchLinePayload(...args));
const flat = (path) => read(path).replace(/\s+/g, ' ');
const choice = (over) => ({
    mode: 'full',
    quantity: '',
    reason: '',
    note: '',
    ...over,
});

test('STK-61: a changed line needs a smaller quantity and a reason; it is refused, never clamped', () => {
    assert.equal(h.dispatchChoiceError(choice(), '10'), null);
    assert.match(
        h.dispatchChoiceError(
            choice({
                mode: 'change',
                quantity: '10',
                reason: 'not_enough_stock',
            }),
            '10',
        ),
        /less than 10/,
    );
    assert.match(
        h.dispatchChoiceError(
            choice({
                mode: 'change',
                quantity: '0',
                reason: 'not_enough_stock',
            }),
            '10',
        ),
        /more than 0/,
    );
    assert.match(
        h.dispatchChoiceError(choice({ mode: 'change', quantity: '6' }), '10'),
        /Pick a reason/,
    );
    assert.match(
        h.dispatchChoiceError(
            choice({ mode: 'not_sent', reason: 'other' }),
            '10',
        ),
        /note/,
    );
    assert.equal(
        h.dispatchChoiceError(
            choice({
                mode: 'change',
                quantity: '6',
                reason: 'batch_expires_soon',
            }),
            '10',
        ),
        null,
    );
});

test('STK-61: payloads carry the batch only when sent and the reason only when short', () => {
    assert.deepEqual(plainPayload('l', '10', 'b', choice()), {
        line_public_id: 'l',
        quantity: '10',
        batch_public_id: 'b',
    });
    assert.deepEqual(
        plainPayload(
            'l',
            '10',
            'b',
            choice({ mode: 'not_sent', reason: 'other', note: ' SYN ' }),
        ),
        { line_public_id: 'l', quantity: '0', reason: 'other', note: 'SYN' },
    );
    assert.deepEqual(
        plainPayload(
            'l',
            '10',
            'b',
            choice({
                mode: 'change',
                quantity: '6',
                reason: 'not_enough_stock',
            }),
        ),
        {
            line_public_id: 'l',
            quantity: '6',
            batch_public_id: 'b',
            reason: 'not_enough_stock',
        },
    );
});

test('STK-61: the receipt says "Sent 6 of 10 (reason)" and asks for the rest', () => {
    assert.equal(
        h.sentShortLabel({
            requestedQuantity: '10.000',
            dispatchedQuantity: '6.000',
            dispatchReason: 'not_enough_stock',
        }),
        'Sent 6 of 10 (not enough stock)',
    );
    assert.equal(
        h.sentShortLabel({
            requestedQuantity: '10.000',
            dispatchedQuantity: '10.000',
            dispatchReason: null,
        }),
        null,
    );
    assert.deepEqual(
        JSON.parse(
            JSON.stringify(
                h.notSentRest([
                    {
                        skuPublicId: 's1',
                        sku: 'A',
                        requestedQuantity: '10.000',
                        dispatchedQuantity: '6.000',
                        dispatchReason: 'not_enough_stock',
                    },
                    {
                        skuPublicId: 's2',
                        sku: 'B',
                        item: 'Item B',
                        stockUnit: 'box',
                        requestedQuantity: '2.500',
                        dispatchedQuantity: '0.000',
                        dispatchReason: 'other',
                    },
                    {
                        skuPublicId: 's3',
                        sku: 'C',
                        requestedQuantity: '1.000',
                        dispatchedQuantity: '1.000',
                        dispatchReason: null,
                    },
                ]),
            ),
        ),
        [
            { skuPublicId: 's1', label: 'A', stockUnit: '', quantity: '4' },
            {
                skuPublicId: 's2',
                label: 'Item B · B',
                stockUnit: 'box',
                quantity: '2.5',
            },
        ],
    );
});

test("STK-61: screens keep Daniel's wording, an outline Return and one filled confirm", () => {
    const dispatch = flat(
        'resources/js/components/inventory/StockRequestDispatchForm.vue',
    );

    for (const text of [
        'Change quantity',
        'Not sent',
        "'lines' }} changed",
        'nothing would be sent',
        'data-testid="dispatch-confirm-send"',
    ]) {
        assert.ok(dispatch.includes(text), text);
    }

    const receipt = flat(
        'resources/js/components/inventory/TransferReceiptForm.vue',
    );

    for (const text of [
        'not sent',
        'The rest is not kept open on this request.',
        'Ask for the rest',
    ]) {
        assert.ok(receipt.includes(text), text);
    }

    assert.doesNotMatch(receipt, /Short by/);
    const dialog = flat(
        'resources/js/components/inventory/ReturnCaseDialog.vue',
    );

    for (const text of [
        'Pick a reason to continue.',
        'Do not write patient details.',
        'This sends the case back. Nothing changes in stock. The proposer can start a new one.',
    ]) {
        assert.ok(dialog.includes(text), text);
    }

    assert.doesNotMatch(dialog, /variant="destructive"/);
});
