import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// UI-P0-2 (UI consistency audit 15 Dec 2026, item S-03): once the consultation is completed, the note, vitals,
// diagnoses and treatment plan cannot be typed into, a banner says why, and Reopen consultation stays usable.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const show = read('resources/js/pages/Clinical/Show.vue');
const plan = read(
    'resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue',
);

const disabledFieldsets = (source, condition) =>
    [...source.matchAll(/<fieldset\s+:disabled="([^"]+)"/g)].filter(
        (match) => match[1] === condition,
    ).length;

test('the vitals and the note-and-diagnoses form are each wrapped in a fieldset disabled after completion', () => {
    assert.equal(disabledFieldsets(show, 'consultationCompleted'), 2);

    const vitals = show.slice(
        show.indexOf('data-testid="consultation-vitals-bar"'),
        // Rebuild page 9 (owner, 22 Dec 2026): the allergies tabs moved into the note card, so the vitals end at the plan.
        show.indexOf('data-testid="consultation-plan-column"'),
    );
    assert.match(vitals, /<fieldset\s+:disabled="consultationCompleted"/);
    assert.match(vitals, /v-model="form\.vitals\.systolic_bp"/);

    const record = show.slice(
        show.indexOf('data-testid="consultation-record-card"'),
        show.indexOf('</form>'),
    );
    const fieldset = record.indexOf(':disabled="consultationCompleted"');
    assert.ok(fieldset > 0);
    assert.ok(record.indexOf('v-model="form.clinical_note"') > fieldset);
    assert.ok(record.indexOf('data-testid="add-diagnosis-tile"') > fieldset);
    // Save stays outside the fieldset; it keeps its own guard.
    assert.ok(record.indexOf('Save clinical record') < fieldset);
});

test('a banner says the record is read only after completion', () => {
    assert.match(
        show,
        /<ReadOnlyBanner\s+v-if="consultationCompleted"[\s\S]*?message="Consultation completed\. The note, vitals, diagnoses and treatment plan are read only\."/,
    );
});

test('the treatment plan body is disabled after completion, and Reopen sits outside it', () => {
    assert.equal(disabledFieldsets(plan, 'plan.checkout !== null'), 1);

    const closed = plan.indexOf('</fieldset>');
    assert.ok(closed > plan.indexOf('data-testid="add-medicine"'));
    assert.ok(plan.indexOf('Reopen consultation') > closed);
    assert.ok(
        plan.indexOf('data-testid="consultation-treatment-actions"') > closed,
    );
});
