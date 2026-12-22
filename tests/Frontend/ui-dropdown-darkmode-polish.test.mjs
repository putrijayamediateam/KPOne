import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

// Rebuild page 7 (owner, 22 Dec 2026): the directory search lives in the left pane, "Search by" is a select.
const patientDirectory = read(
    'resources/js/components/patient/PatientDirectoryPane.vue',
);
const patientFields = read(
    'resources/js/components/patient/PatientFormFields.vue',
);
const patientCreate = read('resources/js/pages/Patient/Create.vue');
const staffDirectory = read('resources/js/pages/Staff/Index.vue');
const registerVisit = read('resources/js/pages/Registration/Create.vue');

test('approved Patient controls use OperationalSelect without changing submitted values', () => {
    assert.match(
        patientDirectory,
        /<OperationalSelect\s+id="patient-search-type"\s+v-model="searchBy"/,
    );
    assert.doesNotMatch(patientDirectory, /<select\b/);

    for (const value of [
        'name',
        'patient_number',
        'nric',
        'passport',
        'phone',
    ]) {
        assert.match(patientDirectory, new RegExp(`value: '${value}'`));
    }

    assert.match(
        patientFields,
        /<OperationalSelect[\s\S]*v-model="fields\.sex"/,
    );
    assert.match(patientFields, /labelledby="patient-gender-label"/);
    assert.doesNotMatch(patientFields, /<select\b/);

    for (const value of ['female', 'male', 'indeterminate', 'unknown']) {
        assert.match(patientFields, new RegExp(`value: '${value}'`));
    }

    // Page review (owner, 4 Dec 2026): the identifier type is always chips (a radiogroup), as on Register visit.
    assert.match(
        patientCreate,
        /:aria-checked="\s*identifier\.identifier_type\s*===\s*option\.value\s*"/,
    );
    assert.match(patientCreate, /value: 'nric', label: 'Malaysian IC'/);
    assert.match(patientCreate, /value: 'passport', label: 'Passport'/);
    assert.match(
        patientCreate,
        /updateIdentifierType\(\s*identifier,\s*option\.value,?\s*\)/,
    );
    assert.doesNotMatch(patientCreate, /<select\b/);
});

test('Patient custom selects retain explicit and unique accessible labels', () => {
    assert.match(patientDirectory, /id="patient-search-type"/);
    assert.match(patientDirectory, /label="Search type"/);
    assert.match(patientFields, /id="patient-gender"/);
    assert.match(patientFields, /id="patient-gender-label"/);
    assert.match(patientCreate, /'patient-identifier-type-' \+ index/);
    assert.match(patientCreate, /'patient-identifier-type-label-' \+\s*index/);
});

test('Staff directory filters use the shared custom select with unchanged criteria', () => {
    assert.doesNotMatch(staffDirectory, /<select\b/);

    for (const [model, id] of [
        ['branch', 'staff-filter-branch'],
        ['department', 'staff-filter-department'],
        ['role', 'staff-filter-role'],
        ['status', 'staff-filter-status'],
    ]) {
        assert.match(
            staffDirectory,
            new RegExp(
                `<OperationalSelect[\\s\\S]*?id="${id}"[\\s\\S]*?v-model="form\\.${model}"`,
            ),
        );
    }

    assert.match(staffDirectory, /router\.get\('\/staff', form/);
    assert.match(
        staffDirectory,
        /Object\.assign\(form, \{[\s\S]*branch: ''[\s\S]*department: ''[\s\S]*role: ''[\s\S]*status: ''/,
    );
});

test('Register Visit uses theme-aware Clean Look selection and readable semantic text', () => {
    // Page review (owner, 4 Dec 2026): an initials circle, not a green wash. Rebuild page 2 (owner, 21 Dec 2026): the
    // prototype's white card with a pale blue initials circle.
    assert.match(
        registerVisit,
        /rounded-full bg-\[#006ae0\]\/10 font-bold text-\[#006ae0\] dark:text-primary/,
    );
    assert.match(registerVisit, /text-foreground/);
    assert.match(registerVisit, /text-muted-foreground/);
    assert.match(registerVisit, /selectedPatient\.fullName/);
    assert.match(registerVisit, /selectedPatient\.patientNumber/);
    assert.match(registerVisit, /patientLine\(selectedPatient\)/);
    assert.match(registerVisit, /patient\.dateOfBirth/);
    assert.match(registerVisit, /patient\.identifier\?\.maskedValue/);
    assert.doesNotMatch(registerVisit, /dark:bg-emerald-(?:50|100|200)/);
});
