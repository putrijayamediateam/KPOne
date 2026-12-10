import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Redesign round 2 (owner, 9 Dec 2026, layout B): New patient in two columns with a dark island footer, and Edit
// patient with the same filled fields, Gender pills and a dark island footer.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const create = read('resources/js/pages/Patient/Create.vue');
const edit = read('resources/js/pages/Patient/Edit.vue');
const fields = read('resources/js/components/patient/PatientFormFields.vue');

test('New patient: two columns, a summary and Create patient in a dark island', () => {
    assert.match(
        fields,
        /'two-col': look === 'register' && newPatient && !section/,
    );
    assert.match(
        fields,
        /\.register-look\.two-col > \.grid \{\s*grid-template-columns: minmax\(0, 1fr\) minmax\(0, 1fr\);/,
    );
    assert.match(create, /w-\[min\(1100px,calc\(100%-32px\)\)\]/);
    const island = create.slice(
        create.indexOf('data-testid="create-patient-island"'),
    );
    assert.match(island, /^[^>]*bg-\[#1c1c1e\][^>]*dark:bg-\[#2c2c2e\]/);
    assert.match(island, /\{\{ islandSummary \}\}/);
    assert.match(island, /form="create-patient-form"/);
    assert.match(create, /'emergency contact set'/);
});

test('Edit patient: the register look and a dark island with the change count, Undo all and Save changes', () => {
    assert.match(edit, /<PatientFormFields\s+look="register"/);
    const island = edit.slice(
        edit.indexOf('data-testid="patient-edit-island"'),
    );
    assert.match(island, /^[^>]*bg-\[#1c1c1e\][^>]*ring-1 ring-white\/10/);
    assert.match(island, /data-testid="patient-edit-changes"/);
    assert.match(island, /text-\[#64b5ff\][^>]*@click="undoAll"/);
    assert.match(island, /No changes yet/);
    assert.match(island, /form="edit-patient-form"[\s\S]*?Save changes/);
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
