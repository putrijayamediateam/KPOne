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
    assert.match(
        loose,
        /v-if="canStart"[^>]*@click="startReview" >Start checking</,
    );
});

test('Accept waits while a correction is typed but not saved', () => {
    assert.match(review, /if \(unsavedChanges\.value\) \{\s+return;\s+\}/);
    assert.match(
        loose,
        /:disabled=" !canMutate \|\| acceptance\.processing \|\| unsavedChanges "/,
    );
    assert.match(
        review,
        /Save or undo your changes on the left before you accept\./,
    );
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
    assert.match(review, /v-if="!editing\.patient"/);
    assert.match(review, /v-if="!editing\.visit"/);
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
    assert.match(review, /correction_required: 'Asked to fix'/);
    assert.match(
        review,
        /duplicate_unresolved: 'Possible duplicate not resolved'/,
    );
    assert.doesNotMatch(review, /category\.replaceAll\('_', ' '\) \}\}/);
    assert.match(
        review,
        /Consent given \{\{ formatDateTime\(intake\.consentedAt\) \}\}/,
    );
    assert.doesNotMatch(review, /\{\{ intake\.publicId \}\}/);
    assert.doesNotMatch(
        review,
        /Encrypted public payload|Controlled alternatives/,
    );
    assert.match(
        review,
        /\{\{ intake\.fields\.full_name \|\| 'Registration Review' \}\}/,
    );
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

test('doctors are cards that say free, waiting or no room, as on Register visit', () => {
    assert.doesNotMatch(review, /doctorOptions/);
    assert.match(loose, /v-for="option in doctorCards"/);
    assert.match(loose, /role="radio"/);

    for (const word of [
        "'Free now'",
        '`${doctor.waiting ?? 0} waiting`',
        "'No room today'",
    ]) {
        assert.ok(review.includes(word), word);
    }

    assert.match(
        review,
        /props\.visitOptions\.doctors\.length === 1\s+\? props\.visitOptions\.doctors\[0\]\.id/,
    );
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
