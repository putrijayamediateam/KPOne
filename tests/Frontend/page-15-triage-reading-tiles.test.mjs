import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const loadReading = async () => {
    const ts = (await import('typescript')).default;
    const js = ts.transpileModule(
        readFileSync(
            new URL(
                '../../resources/js/lib/triage-reading.ts',
                import.meta.url,
            ),
            'utf8',
        ),
        {
            compilerOptions: {
                target: ts.ScriptTarget.ES2022,
                module: ts.ModuleKind.ES2022,
            },
        },
    ).outputText;

    return import(
        `data:text/javascript;base64,${Buffer.from(js).toString('base64')}`
    );
};

// Clinic operation build (owner, 21 Dec 2026, "triage tak sama popupnya"): the triage pop-up follows the prototype:
// back to the visit, labelled reading fields, red flags and yellow signs as fields, the suggested zone, Zone to save, a
// help line and Cancel and Save triage at the bottom. Replaces the page review 15 tiles and the round 2 island.
const page = readFileSync(
    new URL('../../resources/js/pages/Triage/Show.vue', import.meta.url),
    'utf8',
);
const loose = page.replace(/\s+/g, ' ');

test('the pop-up goes back to the visit and is titled Triage · queue number · patient', () => {
    assert.match(
        loose,
        /<BoardDialogFrame :board="board" close-href="\/registration"/,
    );
    assert.match(page, /data-testid="triage-back-to-visit"/);
    assert.match(
        page,
        /`\/visits\/\$\{encodeURIComponent\(visit\.visitNumber\)\}`/,
    );
    assert.match(
        loose,
        /Triage<template v-if="visit\.queueNumber"> · \{\{ visit\.queueNumber \}\}<\/template > · \{\{ visit\.patientName \}\}/,
    );
    // Rebuild page 4 (owner, 22 Dec 2026): "← Back to Visit A-002" as in the prototype; no allergies line in the pop-up.
    assert.match(loose, />Back<\/span > to Visit/);
    assert.doesNotMatch(page, /data-testid="triage-patient-card"/);
});

test('each reading is its own labelled 40px box, four to a row, with no note under it', () => {
    assert.match(loose, /v-for="f in fields"/);
    assert.match(page, /grid-cols-2 gap-2\.5 sm:grid-cols-4/);
    assert.match(loose, /:for="`triage-\$\{f\.key\}`"/);
    // Rebuild page 4 (owner, 22 Dec 2026): the prototype's plain boxes; the help line says to retake a crossed reading.
    assert.match(
        page,
        /h-10 w-full min-w-0 rounded-\[10px\] border-\[1px\] border-solid/,
    );
    assert.doesNotMatch(loose, /Earlier \{\{ earlier\(f\.key\) \}\}/);
    assert.doesNotMatch(page, /Retake: this reading crossed a limit/);
});

test('red flags and yellow signs are fields that open a list, more than one can be ticked', () => {
    assert.match(page, /'Red flags \(any one = Red\)'/);
    assert.match(page, /label: 'Yellow signs'/);
    assert.match(
        loose,
        /v-model="form\[group\.key\]" type="checkbox" :value="sign\.code"/,
    );
    assert.match(page, /\.join\(', '\) \|\| 'None'/);
});

test('the suggested zone line takes its colour once something is entered, and says why', () => {
    assert.match(
        loose,
        /assessment && anythingEntered \? zoneCard\(assessment\.zone\) : 'bg-muted\/60 text-foreground'/,
    );
    assert.match(
        loose,
        /Suggested zone: \{\{ zoneLabel\(assessment\.zone\) \}\}/,
    );
    // Rebuild page 4 (owner, 22 Dec 2026): the prototype's solid colours and words ("Temperature 39.5 °C or more").
    assert.match(page, /red: 'bg-\[#c7141f\] text-white'/);
    assert.match(page, /`Red flag: \$\{signLabels\('red_flag_codes'\)\}`/);
    assert.match(page, /'or more' : 'or less'/);
    assert.match(page, /'All readings within limits'/);
    assert.doesNotMatch(loose, /readings blank\./);
});

test("Tell the doctor now is a tick box that puts the patient on the doctors' alert", () => {
    assert.match(page, /data-testid="triage-tell-doctor"/);
    assert.match(
        page,
        /Tell the doctor now \(an alert on the doctor's screen\)/,
    );
    assert.match(page, /tell_doctor: false,/);
});

test('Zone to save is a select that starts on the suggested zone, with the reason beside it', () => {
    assert.match(
        loose,
        /<OperationalSelect id="triage-zone" v-model="zoneValue"/,
    );
    assert.match(page, /label: 'Use the suggested zone'/);
    assert.match(
        loose,
        /<OperationalSelect id="triage-reason" v-model="reasonValue"/,
    );
    assert.match(page, /Reason for a lower zone \(required\)/);
    assert.doesNotMatch(page, /<select/);
});

test('Cancel and Save triage sit at the bottom; Save stays off while a lower zone is refused', () => {
    assert.equal(page.match(/form="triage-form"/g)?.length, 1);
    assert.match(loose, /readOnly \? 'Close' : 'Cancel'/);
    assert.match(loose, /:disabled="form\.processing \|\| Boolean\(refusal\)"/);
    assert.match(page, /Limits come from the signed Triage guideline/);
    assert.match(page, /data-testid="triage-latest"/);
});

test('a reading cannot run long, and the cursor moves on once it cannot take another digit', () => {
    for (const [key, max, places] of [
        ['systolic_bp', 300, 0],
        ['diastolic_bp', 200, 0],
        ['pulse_bpm', 250, 0],
        ['temperature_celsius', 45, 1],
        ['spo2_percent', 100, 0],
        ['weight_kg', 300, 1],
        ['height_cm', 250, 1],
    ]) {
        assert.match(
            loose,
            new RegExp(
                `key: '${key}',[^}]*max: ${max}, places: ${places},? \\}`,
            ),
            key,
        );
    }

    // Only typing moves on; deleting a digit never jumps away.
    assert.match(page, /inputType\?\.startsWith\('insert'\)/);
    assert.match(loose, /@input="typeReading\(f\.key, \$event\)"/);
    assert.match(loose, /:maxlength=/);
});

test('typing rules: no thousands, a missed point is put back, and complete means no more digits fit', async () => {
    const { tidyReading, readingComplete } = await loadReading();
    const systolic = { max: 300, places: 0 };
    const diastolic = { max: 200, places: 0 };
    const temperature = { max: 45, places: 1 };
    const spo2 = { max: 100, places: 0 };
    const weight = { max: 300, places: 1 };
    const height = { max: 250, places: 1 };

    assert.equal(tidyReading('1208', systolic), '120');
    assert.equal(tidyReading('12a0', systolic), '120');
    assert.equal(tidyReading('12.5', systolic), '125');
    assert.equal(tidyReading('375', temperature), '37.5');
    assert.equal(tidyReading('37.', temperature), '37.');
    assert.equal(tidyReading('37.55', temperature), '37.5');
    assert.equal(tidyReading('655', weight), '65.5');
    assert.equal(tidyReading('120', weight), '120');
    assert.equal(tidyReading('1655', height), '165.5');
    assert.equal(tidyReading('1000', spo2), '100');

    assert.equal(readingComplete('12', systolic), false);
    assert.equal(readingComplete('120', systolic), true);
    assert.equal(readingComplete('90', systolic), true);
    assert.equal(readingComplete('80', diastolic), true);
    assert.equal(readingComplete('11', diastolic), false);
    assert.equal(readingComplete('37', temperature), false);
    assert.equal(readingComplete('37.5', temperature), true);
    assert.equal(readingComplete('98', spo2), true);
    assert.equal(readingComplete('10', spo2), false);
    assert.equal(readingComplete('', systolic), false);
});
