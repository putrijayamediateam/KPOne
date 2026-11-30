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
const block = panel.slice(
    panel.indexOf('data-testid="po-approval-rule"'),
    panel.indexOf(
        '</section>',
        panel.indexOf('data-testid="po-approval-rule"'),
    ),
);

test('the first approval sentence always shows', () => {
    assert.match(
        block,
        /The person who prepared an order never approves\s+it\./,
    );
    // The first sentence sits outside any v-if.
    assert.ok(
        block.indexOf('never approves') < block.indexOf('v-if='),
        'the rule sentence is not conditional',
    );
});

test('"You did not prepare this one." shows only when the server says raisedByYou is false (false, true and missing)', () => {
    const condition = block.match(/<template\s+v-if="([^"]+)"/)?.[1];
    assert.equal(condition, 'row.raisedByYou === false');
    assert.match(block, /You did not prepare this one\./);

    const shows = (raisedByYou) =>
        new Function('row', `return ${condition};`)({ raisedByYou });

    assert.equal(shows(false), true);
    assert.equal(shows(true), false);
    assert.equal(shows(undefined), false);
    assert.equal(shows(null), false);
});
