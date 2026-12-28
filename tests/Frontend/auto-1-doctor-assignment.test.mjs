import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const squash = (text) => text.replace(/\s+/g, ' ');

test('AUTO-1: Register Visit offers Auto only when the server says it is available', () => {
    const page = squash(read('resources/js/pages/Registration/Create.vue'));
    assert.match(
        page,
        /const autoAssign = computed\(\(\) => props\.options\.autoAssign\?\.available === true\)/,
    );
    // Clean Look port (owner, 4 Dec 2026): the doctor select became the demo's doctor cards (name, note, chip).
    assert.match(page, /name: autoAssign\.value \? 'Auto' : 'No doctor'/);
    assert.match(page, /autoCannotChoose\.value \? 'No doctor available now'/);
    assert.match(
        page,
        /chip: autoAssign\.value && !autoCannotChoose\.value \? 'Recommended'/,
    );
    // Free or busy and how many wait; nothing about sales.
    assert.match(
        page,
        /doctor\.free \? 'Free now' : `\$\{doctor\.waiting \?\? 0\} waiting`/,
    );
    assert.match(page, /doctor\.free \? 'Free' : 'Busy'/);
    const block = page.slice(
        page.indexOf('const doctorCards = computed'),
        page.indexOf('const panelOptions'),
    );
    assert.doesNotMatch(block, /sales|target|percent|progress/i);
    assert.match(page, /doctor\.room === false \? 'No room today'/);
    // A single doctor is only preselected when Auto is not available.
    assert.match(page, /props\.options\.autoAssign\?\.available !== true/);
});

test('AUTO-1: choosing a doctor by hand asks for a fixed reason, sent as doctor_override_reason', () => {
    const page = squash(read('resources/js/pages/Registration/Create.vue'));

    for (const code of [
        'patient_requested',
        'continuity',
        'recommended_unavailable',
        'other',
    ]) {
        assert.ok(page.includes(`value: '${code}'`), code);
    }

    assert.match(page, /doctor_override_reason: string;/);
    assert.match(page, /v-model="form\.doctor_override_reason"/);
    assert.match(page, /errorFor\('doctor_override_reason'\)/);
});

test('AUTO-1: the reason is asked only for a doctor other than the one Auto would pick, in the Doctor column', () => {
    const page = squash(read('resources/js/pages/Registration/Create.vue'));
    assert.match(page, /\/registration\/recommended-doctor\?patient_number=/);
    assert.match(
        page,
        /form\.assigned_doctor_user_id !== recommended\.value\?\.id/,
    );
    assert.match(page, /Auto would pick \{\{ recommended\.name \}\}\./);
    assert.match(page, /Pick a reason to continue\./);
    // The reason sits right under the doctor cards, in the same wrapper; Visit reasons come first, as in the demo.
    assert.ok(
        page.indexOf('<VisitReasonPicker') <
            page.indexOf('id="assigned-doctor-label"') &&
            page.indexOf('id="assigned-doctor-label"') <
                page.indexOf('id="doctor-override-reason"'),
    );
    assert.match(page, /This doctor has no room today/);
    assert.match(
        page,
        /Automatic assignment is on, but today's roster is not published/,
    );
    assert.match(page, /If every doctor is busy it picks one of them/);
});

test('AUTO-1: only the Director section on Registration settings switches it, per branch, with a lock version', () => {
    const page = squash(
        read('resources/js/pages/RegistrationSettings/Index.vue'),
    );
    assert.match(page, /v-if="autoAssign\?\.canManage"/);
    assert.match(page, /'\/registration-settings\/auto-assign'/);
    assert.match(page, /lock_version: props\.autoAssign\?\.lockVersion \?\? 0/);
    assert.match(page, /It is off by default\./);
    // Each form is its own card with its own Save; an unsaved change shows a cue and leaving asks first.
    assert.doesNotMatch(page, /fixed inset-x-0 bottom-0/);
    assert.match(page, /Unsaved change\. Press Save to keep it\./);
    assert.match(
        page,
        /useHeldVisit\( \(\) => autoDirty\.value && !autoForm\.processing/,
    );
    assert.match(page, /beforeunload/);
    // Rebuild page 12 (owner, 22 Dec 2026): the prototype's Turn on / Turn off button saves the same field at once.
    assert.match(
        page,
        /autoForm\.enabled = !\(props\.autoAssign\?\.enabled \?\? false\); saveAuto\(\);/,
    );
});

test('AUTO-1: the visit option type carries free and waiting only', () => {
    const types = squash(read('resources/js/types/visit.ts'));
    assert.match(
        types,
        /doctors: Array<\{ id: number; name: string; free\?: boolean; waiting\?: number; room\?: boolean; \}>/,
    );
    assert.match(
        types,
        /autoAssign\?: \{ available: boolean; enabled\?: boolean; overrideReasons: string\[\]; \}/,
    );
});
