import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 9 Dec 2026, page 116 Panel form, layout B (owner pick): the standard back button, who the Panel is on
// the left, how its claims work on the right, choice pills on native radios and one Cancel · Save bar.
const form = readFileSync(
    new URL('../../resources/js/pages/PanelSettings/Form.vue', import.meta.url),
    'utf8',
);

test('the form uses the standard back button and its own title, not PageHeader', () => {
    assert.match(
        form,
        /<BackLink href="\/checkout-settings" label="Panel setup" \/>/,
    );
    assert.doesNotMatch(form, /PageHeader/);
    assert.doesNotMatch(form, /aria-label="Back">←/);
    assert.match(form, /\$\{props\.panel\.name\} · \$\{props\.panel\.code\}/);
});

test('two columns: Panel and contact on the left, verification and claim rules on the right', () => {
    assert.match(form, /grid items-start gap-4 lg:grid-cols-2/);
    assert.match(form, /Claim rules<\/h2>/);
    assert.doesNotMatch(form, /lg:grid-cols-\[1fr_1fr_1fr\]/);
    assert.doesNotMatch(form, /rounded-\[26px\]/);
});

test('the three choices are pills on native radios with a shared name', () => {
    for (const name of ['panel_type', 'verification_mode', 'claim_due_mode']) {
        assert.equal(
            form.match(new RegExp(`name="${name}"`, 'g'))?.length,
            2,
            `${name} has two options`,
        );
    }

    assert.match(form, /has-checked:bg-card/);
    assert.equal(form.match(/:class="choiceTrack"/g)?.length, 3);
});

test('one Save, in a bar that stays in view, with Cancel beside it', () => {
    assert.equal(form.match(/type="submit"/g)?.length, 1);
    assert.match(form, /sticky bottom-3/);
    assert.match(form, /<Link href="\/checkout-settings">Cancel<\/Link>/);
});
