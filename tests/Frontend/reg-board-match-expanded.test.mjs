import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Registration board = demo: a row opens to its details (the existing chevron). The server sends a read-only `details`
// block (masked phone, the Panel's member reference, a timeline in branch time); the page only draws it. Allergies are
// deliberately not shown (owner: doctors only, and no list-level allergy read exists yet).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const rows = read(
    'resources/js/components/patient-board/RegistrationBoardRows.vue',
);
const index = read('resources/js/pages/Registration/Index.vue');
const flat = rows.replace(/\s+/g, ' ');
// Clinic operation (owner, 19 Dec 2026): a row opens the visit pop-up instead of expanding, so the facts live there.
const dialog = read('resources/js/components/patient-board/VisitRowDialog.vue');
const dialogFlat = dialog.replace(/\s+/g, ' ');

test('the opened row shows the demo facts', () => {
    for (const label of [
        'Coverage',
        'Doctor and room',
        'Phone',
        'Today',
        'Visit details',
        'Edit visit',
        'Triage',
    ]) {
        assert.ok(dialogFlat.includes(label), label);
    }
});

test('triage appears only inside the existing triage gate and allergies are not on this screen', () => {
    assert.match(dialog, /v-if="row\.triage\?\.triaged"/);
    assert.doesNotMatch(rows, /[Aa]llerg/);
    assert.doesNotMatch(dialog, /[Aa]llerg/);
});

test('the phone comes masked from the server and the page never builds it from a number', () => {
    assert.match(dialog, /row\.details\?\.phone\s*\?\?\s*'Not recorded'/);
});

test('the subline shows the patient number, age and sex, and the visit reason (prototype)', () => {
    // Rebuild page 1 (owner, 21 Dec 2026): "KP-000877 · 45 M · Cough and flu".
    assert.ok(
        flat.includes(
            '[row.patientNumber, row.patientAgeSex, row.visitNotes]',
        ),
    );
});

test('details travel from the visit row to the board row', () => {
    assert.match(index, /details: visit\.details \?\? null,/);
});
