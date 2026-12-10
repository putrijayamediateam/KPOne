import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page 121 layout B (owner, 8 Dec 2026): the day's methods on the left, the chosen method in the blue card.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/PaymentReconciliations/Index.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('the method list chooses the method shown in the blue card', () => {
    assert.match(flat, /data-testid="terminal-method-row"/);
    assert.match(flat, /:aria-pressed="row\.id === methodId"/);
    assert.match(flat, /@click="choose\(row\)"/);
    assert.match(flat, /<aside id="terminal-chosen"/);
    assert.match(flat, /rgba\(0,122,255,0\.16\)/);
    assert.doesNotMatch(page, /<table/);
});

test('a recorded method shows its result; a correction or an unrecorded method shows the form', () => {
    assert.match(flat, /v-if="!showForm && chosen\?\.close"/);
    assert.match(flat, /data-testid="terminal-result"/);
    assert.match(flat, /@click="correcting = true" >Record a correction</);
    assert.match(
        page,
        /const showForm = computed\(\s*\(\) => correcting\.value \|\| chosen\.value\?\.close == null,?\s*\);/,
    );
    assert.match(flat, /<form v-else id="terminal-record"/);
    assert.match(flat, /@submit\.prevent="recordClose"/);
});

test('one day chooser, the form fields unchanged, no duplicate shortcuts', () => {
    assert.equal([...page.matchAll(/<DateField/g)].length, 1);
    assert.match(flat, /@change="pickDate"/);

    for (const id of [
        'payment-method',
        'sales-count',
        'sales-total',
        'refund-count',
        'refund-total',
        'void-count',
        'void-total',
        'batch-reference',
        'variance-reason',
        'close-notes',
    ]) {
        assert.ok(flat.includes(`id="${id}"`), id);
    }

    assert.doesNotMatch(page, /Load day|Hide helpful info|Related pages/);
});
