import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Redesign round 2 (owner, 9 Dec 2026, layout B): New patient in two columns, and Edit
// patient with the same filled fields, Gender pills. Owner, 29 Dec 2026: the black bar is gone; the foot is the summary, Cancel, then the main button.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const create = read('resources/js/pages/Patient/Create.vue');
const edit = read('resources/js/pages/Patient/Edit.vue');
const fields = read('resources/js/components/patient/PatientFormFields.vue');

test('New patient: two columns, a summary, Cancel and Create patient in the foot', () => {
    assert.match(
        fields,
        /'two-col': look === 'register' && newPatient && !section/,
    );
    assert.match(
        fields,
        /\.register-look\.two-col > \.grid \{\s*grid-template-columns: minmax\(0, 1fr\) minmax\(0, 1fr\);/,
    );
    assert.match(create, /w-\[min\(1100px,calc\(100%-32px\)\)\]/);
    const foot = create.slice(create.indexOf('class="form-foot"'));
    assert.match(foot, /\{\{\s*footSummary\s*\}\}/);
    assert.match(foot, /form="create-patient-form"/);
    assert.match(create, /'emergency contact set'/);
});

test('Edit patient: the register look and a foot with the change count, Undo all and Save changes', () => {
    assert.match(edit, /<PatientFormFields\s+look="register"/);
    const foot = edit.slice(edit.indexOf('class="form-foot"'));
    assert.match(foot, /data-testid="patient-edit-changes"/);
    assert.match(foot, /text-primary[^>]*@click="undoAll"/);
    assert.match(foot, /No changes yet/);
    assert.match(foot, /form="edit-patient-form"[\s\S]*?Save changes/);
});

test('a chosen Gender or ID-type pill is never bold', () => {
    assert.doesNotMatch(
        fields,
        /fields\.sex === option\.value\s*\?\s*'font-semibold/,
    );
    assert.doesNotMatch(
        create,
        /option\.value\s*\?\s*'font-semibold text-foreground'/,
    );
});
