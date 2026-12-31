import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    'resources/js/pages/ConsultationSettings/Index.vue',
    'utf8',
);
const service = readFileSync(
    'app/Domain/Clinical/Services/DiagnosisPresetSettingsService.php',
    'utf8',
);
const controller = readFileSync(
    'app/Http/Controllers/DiagnosisPresetSettingsController.php',
    'utf8',
);

test('Consultation settings replicates diagnosis list, batch add and status filter', () => {
    for (const label of [
        'Consultation settings',
        'Panel Setup',
        'Diagnosis list',
        'Add diagnosis',
        'Add more diagnosis',
        'Edit diagnosis',
        'Archive',
    ]) {
        assert.ok(page.includes(label));
    }

    assert.match(
        page,
        /value: 'all'[\s\S]*value: 'active'[\s\S]*value: 'archived'/,
    );
    // Settings rebuild (owner OK pending, 22 Dec 2026): the shared Settings header carries the clinic settings tabs.
    assert.match(page, /<SettingsFrame current="consultation" \/>/);
    // Settings rebuild (owner, 31 Dec 2026): modules that do not exist yet are no longer listed.
    assert.doesNotMatch(page, /Antenatal record|Dental chart|NCD follow-up/);
    assert.match(page, /maxlength="500"/);
    assert.match(
        page.replace(/\s+/g, ' '),
        /Saved encounter diagnoses keep their text/,
    );
    assert.doesNotMatch(
        page,
        /Delete|localStorage|sessionStorage|diagnosis_code|code_system/,
    );
});

test('Preset settings mutations retain authority, versions, retry keys and filters', () => {
    for (const field of [
        'expected_branch_id',
        'lock_version',
        'idempotency_key',
        'statusKeys',
        'crypto.randomUUID()',
        'InputError',
        'names.',
    ]) {
        assert.ok(page.includes(field));
    }

    assert.match(page, /@change="go"/);
    assert.match(page, /status: props.status/);
    assert.match(controller, /to_route\('diagnosis-presets.index'/);
    assert.match(controller, /redirectTo\(route\('diagnosis-presets.index'/);
    assert.doesNotMatch(controller, /\bback\(/);
    assert.match(service, /catalogue.settings.manage.organisation/);
    assert.doesNotMatch(
        service,
        /EncounterDiagnosis|encounter_diagnoses|Patient::|patient_id/,
    );
});
