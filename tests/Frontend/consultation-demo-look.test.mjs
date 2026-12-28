import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Demo Consultation port (owner, 1 Dec 2026: "design sama, perkataan ikut KPOne"). Look only: every safety control and
// function stays; the Proposal items of the demo are not built.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const show = read('resources/js/pages/Clinical/Show.vue');
const treatment = read(
    'resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue',
);
const waiting = read(
    'resources/js/components/clinical/WaitingPatientsButton.vue',
);

test('the gradient patient card keeps the triage zone chip and the allergy status is one line under it', () => {
    assert.match(show, /data-testid="consultation-triage-zone"/);
    assert.match(show, /data-testid="consultation-allergy-line"/);
    assert.ok(
        show.indexOf('consultation-patient-grid') <
            show.indexOf('consultation-allergy-line'),
    );
    assert.ok(
        show.indexOf('consultation-allergy-line') <
            show.indexOf('<AllergyProblemPanel'),
    );

    // Owner, 28 Dec 2026: the allergy line is its own component, where allergies are also recorded.
    const bar = readFileSync(
        'resources/js/pages/Clinical/Partials/AllergyBar.vue',
        'utf8',
    );

    for (const text of [
        'Allergy status not yet reviewed',
        'No known allergies',
        ' · review required',
    ]) {
        assert.ok(bar.includes(text), text);
    }
});

test('vitals show as four tiles (BP, Temperature, Pulse, SpO₂) from the same form values', () => {
    // Owner, 28 Dec 2026: the second set of tiles at the bottom is gone; the blue card's own tiles are the one place.
    assert.doesNotMatch(show, /data-testid="vitals-tiles"/);
    assert.match(show, /data-testid="consultation-hero-vitals"/);

    for (const label of [
        "label: 'BP'",
        "label: 'Temperature'",
        "label: 'Pulse'",
        "label: 'SpO₂'",
    ]) {
        assert.ok(show.includes(label), label);
    }

    assert.match(show, /form\.vitals\.systolic_bp \|\| '—'/);
    assert.match(show, /data-testid="vitals-unsaved"/);
});

test('medicines are row cards with name, directions, quantity and a Withdraw button; the allergy rule stays', () => {
    assert.match(treatment, /data-testid="medicine-row-quantity"/);
    assert.equal((treatment.match(/>Withdraw<\/Button/g) ?? []).length, 2);
    assert.ok(
        treatment.includes(
            'New or changed medicine instructions require a current Allergy',
        ),
    );
    assert.ok(treatment.includes('Find medicine'));
});

// Page review 20 (owner, 8 Dec 2026, layout C): no right column. The waiting patients are in the header; the
// treatment room, documents and past consultations are tabs of the work area; helpful info sits under the patient.
// Prototype (owner, 21 Dec 2026): the header keeps the board's title; the waiting patients and helpful info are gone.
test('the header has no waiting-patients button; Treatment room, Documents and Past consultations are in the right column', () => {
    const header = show.slice(
        show.indexOf('data-testid="consultation-header"'),
        show.indexOf('</header>'),
    );
    assert.ok(!header.includes('<WaitingPatientsButton'));
    const plan = show.indexOf('data-testid="consultation-plan-column"');

    for (const id of [
        'consultation-treatment-room',
        'consultation-documents',
        'consultation-history-pane',
        'call-treatment',
    ]) {
        assert.ok(show.indexOf(`data-testid="${id}"`) > plan, id);
    }

    const record = show.indexOf('data-testid="consultation-record-column"');
    assert.ok(!show.includes('<HelpfulInfoPanel'));
    assert.ok(show.indexOf('data-testid="consultation-past-visits"') > record);
    assert.ok(show.indexOf('data-testid="consultation-past-visits"') < plan);
    assert.doesNotMatch(show, /data-testid="consultation-my-queue"/);
    assert.match(waiting, /emit\('ownCount', own\)/);
    assert.match(waiting, /total === 1 \? 'patient' : 'patients'/);
});

test('the header is the board title and the back link; the hero card holds Hold, Call again and Complete', () => {
    const header = show.slice(
        show.indexOf('data-testid="consultation-header"'),
        show.indexOf('</header>'),
    );

    for (const text of [
        'data-testid="consultation-page-title"',
        'Consultation queue',
        'data-testid="consultation-back-to-board"',
    ]) {
        assert.ok(header.includes(text), text);
    }

    const hero = show.slice(
        show.indexOf('data-testid="consultation-hero"'),
        show.indexOf('data-testid="consultation-columns"'),
    );

    for (const text of [
        'On Hold',
        'Resume Consultation',
        'data-testid="recall-patient"',
        'data-testid="header-complete-consultation"',
        'data-testid="consultation-finish-bar"',
    ]) {
        assert.ok(hero.includes(text), text);
    }
});

// Owner, 28 Dec 2026: vitals are typed in the blue card, above the allergy line, not at the bottom of the page.
test('vitals are typed in the blue card, saved with the clinical record', () => {
    const editor = show.indexOf('data-testid="consultation-vitals-bar"');
    assert.ok(show.indexOf('data-testid="consultation-hero"') < editor);
    assert.ok(editor < show.indexOf('data-testid="consultation-allergy-line"'));
    assert.match(show, /data-testid="vitals-save-hint"/);
    assert.ok(show.includes('Vitals save with the clinical record.'));
});

test('safety controls and functions are kept', () => {
    for (const text of [
        '<AllergyProblemPanel',
        'Save clinical record',
        'Resume Consultation',
        'data-testid="held-notice"',
        '<TreatmentPlanPanel',
        '<DiagnosisPresetPicker',
        'Medical certificates',
        'Referral letters',
        'Time slip',
    ]) {
        assert.ok(show.includes(text), text);
    }
});

test('the demo Proposal items are not built', () => {
    for (const text of [
        'Diagnosis templates',
        'Dose check',
        'Show the patient',
        'Package prompt',
        'Route A1',
        'Proposal: needs owner approval',
    ]) {
        assert.ok(!show.includes(text), text);
        assert.ok(!treatment.includes(text), text);
    }
});
