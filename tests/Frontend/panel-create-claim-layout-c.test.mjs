// Page review 108, layout C (owner, 8 Dec 2026): the New claim page puts the patient, the invoice figures, the Panel
// share and Create claim in one blue top card, with the items and the claim form below it.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const create = readFileSync(
    new URL('../../resources/js/pages/PanelClaims/Create.vue', import.meta.url),
    'utf8',
);

test('the title line uses the shared back button and the errors show as a tint', () => {
    assert.match(
        create,
        /<BackLink href="\/panel-claims" label="Panel claims" \/>/,
    );
    assert.match(create, /bg-destructive\/10/);
    assert.doesNotMatch(create, /radial-gradient|rounded-\[14px\]|>←</);
});

test('the blue top card holds the patient, the three invoice figures and the Panel share', () => {
    const hero = create.slice(
        create.indexOf('data-testid="create-hero"'),
        create.indexOf('aria-labelledby="h-items"'),
    );

    assert.match(hero, /rgba\(0,122,255,0\.16\)/);
    assert.match(hero, /dark:bg-\[linear-gradient/);
    assert.match(hero, /allocation\.patientName/);
    assert.match(hero, /aria-label="Invoice amount breakdown"/);
    assert.equal(hero.match(/bg-card\/70/g)?.length, 3);
    assert.match(hero, /Panel share to claim/);
    assert.match(hero, /max-lg:hidden/);
    // The three columns start at 1280 px; below that the card stacks so large amounts still fit.
    assert.match(
        hero,
        /xl:grid-cols-\[minmax\(0,16rem\)_minmax\(0,1fr\)_auto\]/,
    );
});

test('one Create claim button shows at a time: in the top card on a wide screen, under the form below 1024 px', () => {
    assert.equal(create.match(/type="submit"/g)?.length, 2);
    assert.match(create, /class="mt-1 flex gap-2 max-lg:hidden"/);
    assert.match(
        create,
        /class="flex flex-wrap items-center gap-2\.5 lg:hidden"/,
    );
});

test('the form uses the shared text box, a soft drop area and one summary line', () => {
    assert.match(create, /<Textarea\s+id="remarks"/);
    assert.doesNotMatch(create, /border-dashed|Before you create/);
    assert.match(create, /data-testid="create-summary"/);
    assert.match(create, /lines\.length === 1 \? 'item' : 'items'/);
    // On a phone the Rate column folds away so the items table does not scroll sideways.
    assert.equal(create.match(/max-sm:hidden/g)?.length, 2);
});
