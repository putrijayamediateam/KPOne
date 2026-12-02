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

    for (const text of [
        'Allergy status not yet reviewed',
        'No known allergies',
        ' · review required',
    ]) {
        assert.ok(show.includes(text), text);
    }
});

test('vitals show as four tiles (BP, Temperature, Pulse, SpO₂) from the same form values', () => {
    assert.match(show, /data-testid="vitals-tiles"/);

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

test('the right column has My queue (count and waiting button), Treatment room, Documents and helpful info; Past visits is on the left', () => {
    const right = show.indexOf('data-testid="consultation-right"');

    for (const id of [
        'consultation-my-queue',
        'consultation-my-queue-count',
        'consultation-treatment-room',
        'consultation-documents',
    ]) {
        assert.ok(show.indexOf(`data-testid="${id}"`) > right, id);
    }

    assert.ok(show.indexOf('<HelpfulInfoPanel') > right);
    assert.ok(show.indexOf('<WaitingPatientsButton') > right);
    assert.ok(show.indexOf('data-testid="call-treatment"') > right);
    assert.ok(
        show.indexOf('data-testid="consultation-past-visits"') <
            show.indexOf('data-testid="consultation-record-column"'),
    );
    assert.match(show, /@own-count="ownWaiting = \$event"/);
    assert.match(waiting, /emit\('ownCount', own\)/);
});

test('one header line: title, queue number and Serving chip, with Hide helpful info, Hold, Call again and Complete', () => {
    const header = show.slice(
        show.indexOf('data-testid="consultation-header"'),
        show.indexOf('</header>'),
    );

    for (const text of [
        'data-testid="consultation-page-title"',
        'clinical.queue.queueNumber',
        'data-testid="consultation-serving-chip"',
        'Hide helpful info',
        'On Hold',
        'Resume Consultation',
        'data-testid="recall-patient"',
        'data-testid="header-complete-consultation"',
        '<WorkspaceBranchSwitcher',
    ]) {
        assert.ok(header.includes(text), text);
    }
});

test('vitals are a left-column card of 2 by 2 tiles, saved with the clinical record', () => {
    assert.ok(
        show.indexOf('data-testid="consultation-allergy-line"') <
            show.indexOf('data-testid="consultation-vitals-bar"'),
    );
    assert.match(show, /data-testid="vitals-save-hint"/);
    assert.ok(show.includes('Saved with Save clinical record.'));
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
        'Attendance confirmation',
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
