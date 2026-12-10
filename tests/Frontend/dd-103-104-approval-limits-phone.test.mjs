import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// DD-103: below lg each approver is a card with the two limits stacked and
// 44 px Save and Clear. DD-104: Save is off with "Enter a limit to continue."
// while the limit box is blank.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/BillingApprovalLimits/Index.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('DD-103 (Clean Look): a selectable approver list and a side panel with the two limits, 44 px Save and Clear below lg', () => {
    // The approver table is read-only; the name is a button that selects the approver.
    assert.match(flat, /<table class="w-full text-left text-sm">/);
    assert.match(flat, /:aria-pressed="selected\?\.id === row\.id"/);
    assert.match(flat, /@click="chooseApprover\(row\.id\)"/);
    // The selected approver's two limits are edited in the aside, with the same labels as before.
    assert.match(flat, /<aside v-if="selected"/);

    for (const label of [
        'Panel approval limit (sen)',
        'Pay later approval limit (sen)',
    ]) {
        assert.ok(flat.includes(label), label);
    }

    assert.equal(
        [...page.matchAll(/class="(?:px-1 )?max-lg:min-h-11"/g)].length,
        4,
    );
});

test('DD-104: Save is off with a hint until a limit is typed', () => {
    assert.match(
        page,
        /const isBlank = \(row: ApproverRow, capability: 'panel' \| 'deferment'\) =>/,
    );

    for (const kind of ['panel', 'deferment']) {
        assert.match(
            flat,
            new RegExp(`:disabled=" ?isBlank\\(row, '${kind}'\\) ?"`),
            kind,
        );
        assert.ok(flat.includes(`v-if="isBlank(row, '${kind}')"`), kind);
    }

    assert.equal([...page.matchAll(/Enter a limit to continue\./g)].length, 2);
    assert.match(flat, /if \(isBlank\(row, capability\)\) \{ return; \}/);
});
