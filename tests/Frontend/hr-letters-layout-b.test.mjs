// Letters in the look of the HR prototype (owner, 31 Dec 2026): the Notices header, the dark blue summary, one table with
// status pills, one letter in a pop-up, and the form with the letter beside it.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/HR/Letters.vue');
const form = read('resources/js/components/hr/notices/LetterForm.vue');
const composable = read('resources/js/composables/hr/useLettersPage.ts');
const flat = page.replace(/\s+/g, ' ');

test('section tabs move on the click and keep the page state', () => {
    assert.match(flat, /:model-value="shownTab" :options="tabs"/);
    assert.match(composable, /shownTab\.value = String\(value\)/);
    assert.match(composable, /preserveScroll: true, preserveState: true/);
});

test('the issued list has status pills with counts, and one letter opens in a pop-up', () => {
    assert.match(flat, /data-test="issued-filter"/);
    assert.match(page, /\['waiting', 'Not given yet'\]/);
    assert.match(page, /\['closed', 'Void or replaced'\]/);
    assert.match(flat, /v-for="letter in shown"/);
    assert.match(flat, /letter.id === chosen && 'row-chosen'/);
    assert.match(flat, /Open to print<\/Link/);
    assert.doesNotMatch(page, /<Sheet|HelpfulInfo/);
});

test('a letter just issued opens by itself, and the form closes', () => {
    assert.match(
        flat,
        /watch\( issuedLetter, \(id\) => \{ if \(id\) \{ chosen.value = id;/,
    );
    assert.match(composable, /onSuccess: \(\) => \(issue\.open = false\)/);
    assert.match(flat, /data-test="letter-issue-open" @click="startIssue\(\)"/);
    assert.match(flat, /@click="startIssue\(letter\)"/);
});

test('my letters and template rows work from anywhere in the row', () => {
    assert.match(flat, /@click="openRow\(\$event, letterUrl\(letter.id\)\)"/);
    assert.match(
        flat,
        /template.retired \? null : \(\) => startTemplate\(template\)/,
    );
});

test('the paper beside the form stays white in dark mode', () => {
    assert.match(form, /bg-white[^"]*text-\[#1d1d1f\]/);
    assert.match(form, /\{\{ preview\.text \?\? live \}\}/);
});
