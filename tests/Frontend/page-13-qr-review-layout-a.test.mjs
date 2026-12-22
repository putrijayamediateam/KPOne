import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 13 (owner, 7 Dec 2026): the online check-in review page uses layout A, two columns.
const review = readFileSync(
    new URL(
        '../../resources/js/pages/RegistrationReview/Show.vue',
        import.meta.url,
    ),
    'utf8',
);
const loose = review.replace(/\s+/g, ' ');

test('Start checking uses the existing review-start action, only while a form can be started', () => {
    assert.match(
        review,
        /postAction\(`\/registration-review\/\$\{props\.intake\.publicId\}\/start`, \{\s+lock_version: props\.intake\.lockVersion,\s+\}\)/,
    );
    assert.match(
        review,
        /\['pending', 'correction_required'\]\.includes\(props\.intake\.status\)/,
    );
    // Rebuild page 5 (owner, 22 Dec 2026): the prototype's blue bar with Start checking.
    assert.match(
        loose,
        /v-if="canStart"[\s\S]*?@click="startReview" > Start checking </,
    );
});

test('Accept waits while a correction is typed but not saved', () => {
    // Rebuild page 5 (owner, 22 Dec 2026): the prototype's yellow "Before you accept: …" line names what is missing.
    assert.match(
        review,
        /if \(unsavedChanges\.value \|\| missing\.value\.length > 0\) \{\s+return;\s+\}/,
    );
    assert.match(review, /'save or undo your changes on the left'/);
    assert.match(loose, /Before you accept: \{\{ missing\.join\(', '\) \}\}\./);
    // The comparison is against the saved form, never the lock version, so a started review is not "unsaved".
    assert.match(
        review,
        /\(correction\[key\] \?\? null\) !== \(props\.intake\.fields\[key\] \?\? null\)/,
    );
    assert.doesNotMatch(review, /correction\.isDirty/);
});

test('a saved correction takes the saved values back and closes the edit parts', () => {
    const save = review
        .split('const saveCorrection = () =>')[1]
        .split('const accept')[0];

    assert.match(save, /onSuccess: \(\) => \{/);
    assert.match(save, /props\.intake\.fields\[key\]/);
    assert.match(save, /editing\.value = \{ patient: false, visit: false \}/);
});

test('the details read as a list first, and each part opens on its own Edit or on a server error', () => {
    // Rebuild page 5: facts as the prototype's white tiles; one Edit opens both parts.
    assert.match(review, /v-if="!editing\.patient"/);
    assert.match(review, /v-for="x in visitFacts"/);
    assert.match(review, /editing\.value = \{ patient: true, visit: true \}/);
    assert.match(
        review,
        /editing\.value\.patient \|\|= hasErrors\(patientKeys\)/,
    );
    assert.match(review, /editing\.value\.visit \|\|= hasErrors\(visitKeys\)/);
});

test('with no possible match the choice starts on a new patient', () => {
    assert.match(
        review,
        /if \(props\.intake\.duplicateCandidates\.length === 0\) \{\s+acceptance\.resolution = 'create';/,
    );
});

test('plain words replace codes: status, reject reasons, consent time, header', () => {
    assert.match(review, /under_review: 'Being checked'/);
    assert.match(review, /correction_required: 'Asked to correct'/);
    // Rebuild page 5 (owner, 22 Dec 2026): Reject takes a typed reason, so there is no reason list to word.
    assert.match(review, /'Reject reason \*'/);
    assert.doesNotMatch(review, /category\.replaceAll\('_', ' '\) \}\}/);
    // Rebuild page 5 (owner, 22 Dec 2026, "buat semua sama"): the prototype's footer line has no consent time.
    assert.match(
        loose,
        /Nothing is created until you accept\. Accepting creates or matches the patient, the visit and the queue entry in one step\./,
    );
    assert.doesNotMatch(review, /\{\{ intake\.publicId \}\}/);
    assert.doesNotMatch(
        review,
        /Encrypted public payload|Controlled alternatives/,
    );
    // Rebuild page 5: the prototype's title and sub line.
    assert.match(review, />Registration Review<\/h1>/);
    assert.match(review, /Registration · Online Check-in Requests/);
});

test('the same IC or passport is picked for the CA to check; a soft match is left to choose', () => {
    assert.match(review, /exactIdentifier: boolean;/);
    assert.match(
        review,
        /const exactMatch = props\.intake\.duplicateCandidates\.find\(\s+\(candidate\) => candidate\.exactIdentifier,\s+\);/,
    );
    assert.match(
        review,
        /if \(exactMatch\) \{\s+acceptance\.resolution = 'match';\s+acceptance\.patient_number = exactMatch\.patientNumber;/,
    );
    assert.match(loose, /v-if="candidate\.exactIdentifier"[^>]*>Same IC</);
    assert.match(loose, /Picked for you; check the name and birth date/);
});

// Rebuild page 5 (owner, 22 Dec 2026): Doctor is the prototype's select; each doctor still says free, waiting or no room.
test('the doctor select says free, waiting or no room for each doctor', () => {
    assert.match(
        loose,
        /v-model="acceptance\.assigned_doctor_user_id" :options="doctorOptions"/,
    );

    for (const word of [
        "'Free now'",
        '`${doctor.waiting ?? 0} waiting`',
        "'No room today'",
    ]) {
        assert.ok(review.includes(word), word);
    }

    // Rebuild page 5 (owner, 22 Dec 2026): the select starts on the prototype's "Auto (recommended)".
    assert.match(review, /\{ value: '', label: 'Auto \(recommended\)' \}/);
    assert.match(review, /assigned_doctor_user_id: '' as string \| number/);
});

test('the wait counts up while the page stays open, and the clock stops on leaving', () => {
    assert.match(
        review,
        /setInterval\(\(\) => \(now\.value = Date\.now\(\)\), 30_000\)/,
    );
    assert.match(review, /onBeforeUnmount\(\(\) => clearInterval\(clock\)\)/);
    assert.match(
        review,
        /\(now\.value - new Date\(props\.intake\.submittedAt\)/,
    );
});
