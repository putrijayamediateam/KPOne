import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 9 Dec 2026, page 116 Panel form, layout B (owner pick): the standard back button, who the Panel is on
// the left, how its claims work on the right, choice pills on native radios and one Cancel · Save bar.
// Billing and Panel page 9 (owner, 28 Dec 2026): the form is the prototype's pop-up over the Panels list, one grid of
// boxes with select boxes for the three choices.
const form = readFileSync(
    new URL('../../resources/js/pages/PanelSettings/Form.vue', import.meta.url),
    'utf8',
);

test('the form is a pop-up over the Panels list with its own title, not PageHeader', () => {
    assert.match(
        form,
        /<BoardDialogFrame close-href="\/checkout-settings" width="820px">/,
    );
    assert.match(form, /<PanelsList v-bind="list" backdrop \/>/);
    assert.match(form, /editing \? 'Edit panel' : 'Add panel'/);
    assert.doesNotMatch(form, /PageHeader/);
});

test('one grid of boxes, three to a line on a computer', () => {
    assert.match(
        form,
        /grid items-start gap-x-3 gap-y-3\.5 sm:grid-cols-2 lg:grid-cols-3/,
    );
    assert.doesNotMatch(form, /rounded-\[26px\]/);
});

test('the three choices are select boxes with an accessible name', () => {
    for (const label of [
        'Panel type',
        'How to verify',
        'Claim submission due date',
    ]) {
        assert.match(form, new RegExp(`<select[^<]*aria-label="${label}"`));
    }
});

test('one Save, in a bar that stays in view, with Cancel beside it', () => {
    assert.equal(form.match(/type="submit"/g)?.length, 1);
    assert.match(form, /sticky bottom-0/);
    assert.match(form, /<Link href="\/checkout-settings">Cancel<\/Link>/);
});
