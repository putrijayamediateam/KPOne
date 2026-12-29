import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// DD-103: on a phone each approver is a card with labelled limits and 44 px Change and Clear.
// DD-104: Save is off until a limit really changes, and an emptied box points to Clear limit.
// Page 10 (owner, 28 Dec 2026): one table with a Change pop-up instead of the side panel.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/BillingApprovalLimits/Index.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('DD-103: one approver table that stacks on a phone, with 44 px Change and Clear limit', () => {
    assert.match(flat, /<table v-else class="[^"]*max-md:block/);
    assert.match(flat, /@click="openEdit\(row\)"/);
    assert.match(flat, /@click="askClear\(editing, 'panel'\)"/);
    assert.match(flat, /@click="askClear\(editing, 'deferment'\)"/);

    for (const label of ['Panel approval limit', 'Pay later approval limit']) {
        assert.ok(flat.includes(`>${label} (RM)</label`), label);
    }

    assert.equal([...page.matchAll(/max-lg:h-11"/g)].length, 1);
});

test('DD-104: Save is off until a limit changes, and an emptied box never clears a limit', () => {
    assert.match(flat, /:disabled="!canSave"/);
    assert.match(flat, /changes\.value\.length > 0/);
    assert.ok(page.includes('To remove this limit, use Clear limit.'));
    assert.match(
        flat,
        /changes\.value\.every\(\(capability\) => !hintFor\(capability\)\)/,
    );
});
