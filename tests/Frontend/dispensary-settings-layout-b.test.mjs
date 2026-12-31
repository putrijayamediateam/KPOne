// Page review 33 (owner, 8 Dec 2026, "Build B"): Dispensary settings is one blue card with the switch and the path a
// consultation case takes; a back button; no "who can change it" list; soft cards.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Dispensary/Settings.vue',
        import.meta.url,
    ),
    'utf8',
);
const template = page.slice(page.indexOf('<template>'));

// Rebuild page 12 (owner, 23 Dec 2026): the Settings header replaces the back button.
test('the page uses the Settings header on the Dispensary settings tab', () => {
    assert.match(template, /<SettingsFrame current="dispensary" \/>/);
});

// Owner, 23 Dec 2026: the doctor's check is removed; the allergy switch is the page's only switch.
test('the allergy switch sits in its own tile and still saves with the same payload', () => {
    assert.doesNotMatch(template, /data-testid="doctor-check-setting"/);
    assert.match(template, /data-testid="allergy-question-setting"/);
    assert.match(page, /allergy_question_required: value === 'every'/);
    assert.match(page, /lock_version: props\.settings\.lockVersion/);
    assert.match(template, /label="Allergy check before Complete"/);
});

test('no role list and no outlined cards', () => {
    assert.doesNotMatch(template, /Who can change it/);
    assert.doesNotMatch(template, /border-dashed|rounded-xl border bg-card/);
});
