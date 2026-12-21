import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review (owner, 4 Dec 2026): the profile names a passport as Passport, and its identifier form uses the
// same labelled type chips as New patient, keeps the page in place on an error and has a Cancel.
const show = readFileSync('resources/js/pages/Patient/Show.vue', 'utf8');

test('profile detail row labels a passport as Passport', () => {
    assert.match(show, /type === 'passport' \? 'Passport' : 'IC'/);
    assert.match(show, /'Add identifier'\s*:\s*'Add first identifier'/);
});

test('identifier form uses labelled type chips, not a native select', () => {
    assert.doesNotMatch(show, /<select/);
    assert.match(
        show,
        /role="radiogroup"\s+aria-labelledby="identifier-type-label"/,
    );
    assert.match(
        show,
        /:aria-checked="\s*identifierForm\.identifier_type\s*===\s*option\.value\s*"/,
    );
    assert.match(show, /identifierIssuer\(/);
    assert.match(show, />Cancel<\/Button/);
    assert.match(show, /preserveScroll: true,\s*onSuccess/);
    assert.match(show, /useClearErrorsOnEdit\(identifierForm\)/);
});

// Redesign round 2 (owner OK 9 Dec 2026): the tabs are the segmented sliding pill.
test('design B: profile card on the left, visits, identifiers and record history in tabs', () => {
    assert.match(show, /lg:grid-cols-\[340px_minmax\(0,1fr\)\]/);
    assert.match(
        show,
        /<OperationalTabs\s+v-model="tab"\s+:tabs="profileTabs"\s+label="Patient record"\s+variant="segmented"/,
    );

    for (const panel of ['Visits', 'Identifiers', 'Record history']) {
        assert.match(
            show,
            new RegExp(`role="tabpanel"\\s+aria-label="${panel}"`),
        );
    }

    // An empty row offers "+ Add" only to someone who may edit; the missing identifier opens the Identifiers tab.
    assert.match(
        show,
        /v-if="\s*row\.value === '—' && patient\.can\.update\s*"/,
    );
    assert.match(show, /@click="addFirstIdentifier"/);
    assert.doesNotMatch(show, /Hide helpful info/);
});

test('profile hides the placeholder cards and tile it has no data for', () => {
    for (const placeholder of [
        "title: 'Still to collect'",
        "title: 'Panel'",
        "title: 'Problems the doctor noted'",
        "note: 'branches used'",
    ]) {
        assert.ok(
            !show.includes(placeholder),
            `profile still shows the placeholder ${placeholder}`,
        );
    }
});

test('Register visit from the profile opens over that profile and closes back to it', () => {
    const create = readFileSync(
        'resources/js/pages/Registration/Create.vue',
        'utf8',
    );

    assert.match(
        show,
        /'\/registration\/create\?from=patient&patient=' \+\s*encodeURIComponent\(patient\.patientNumber\)/,
    );
    assert.match(show, /<Head v-if="!backdrop"/);
    assert.match(
        create,
        /defineAsyncComponent\(\s*\(\) => import\('@\/pages\/Patient\/Show\.vue'\)/,
    );
    assert.match(create, /<PatientProfile v-bind="profile" backdrop \/>/);
    assert.match(create, /router\.visit\(closeHref\)/);
    // Rebuild page 2 (owner, 21 Dec 2026): like the prototype, only the × closes; there is no Cancel button.
    assert.equal(create.match(/:href="closeHref"/g)?.length, 1);
    assert.match(create, /return_to_patient: true/);
});

test('Edit patient sits over the blurred profile with Cancel and Save in a footer below the scrolling form', () => {
    const edit = readFileSync('resources/js/pages/Patient/Edit.vue', 'utf8');
    const fields = readFileSync(
        'resources/js/components/patient/PatientFormFields.vue',
        'utf8',
    );

    assert.match(
        edit,
        /defineAsyncComponent\(\s*\(\) => import\('@\/pages\/Patient\/Show\.vue'\)/,
    );
    assert.match(edit, /<PatientProfile v-bind="profile" backdrop \/>/);
    assert.match(edit, /<form\s+id="edit-patient-form"/);
    assert.match(
        edit,
        /<footer\s+class="flex shrink-0[^"]*border-t[^"]*"\s*>[\s\S]*form="edit-patient-form"[\s\S]*Save changes/,
    );
    assert.doesNotMatch(edit, /sticky bottom-0/);
    assert.doesNotMatch(edit, /font-medium uppercase/);
    // The WhatsApp button sits beside the phone number, inside the PhoneInput row.
    assert.match(fields, /<template #after>\s*<WhatsAppLink/);
});

test('Edit patient design A: a section menu, one section at a time, old values beside changed fields', () => {
    const edit = readFileSync('resources/js/pages/Patient/Edit.vue', 'utf8');
    const fields = readFileSync(
        'resources/js/components/patient/PatientFormFields.vue',
        'utf8',
    );
    const mark = readFileSync(
        'resources/js/components/patient/ChangedMark.vue',
        'utf8',
    );

    for (const label of ['Identity', 'Contact', 'Emergency', 'Address']) {
        assert.match(edit, new RegExp(`label: '${label}'`));
    }

    assert.match(edit, /:section="activeSection"/);
    assert.match(edit, /:original-values="loaded"/);
    // A server message in a closed section opens that section before the field is focused.
    assert.match(edit, /watch\(sectionsWithErrors,/);
    assert.match(edit, /changes\.length === 1 \? 'change' : 'changes'/);
    assert.match(edit, /Change on the profile ›/);
    assert.doesNotMatch(edit, /Hide helpful info|Edit Patient Master|showInfo/);

    for (const section of ['identity', 'contact', 'emergency', 'address']) {
        assert.match(fields, new RegExp(`shows\\('${section}'\\)`));
    }

    // Every Changed marker in the form also carries the loaded value.
    assert.equal(
        fields.match(/<ChangedMark\b/g)?.length,
        fields.match(/:was="\s*originalValues/g)?.length,
    );
    assert.match(mark, /was \{\{ was \|\| 'empty' \}\}/);
});
