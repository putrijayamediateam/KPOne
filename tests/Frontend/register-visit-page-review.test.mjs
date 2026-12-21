import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review (owner, 6 Dec 2026): Register visit fixes.
const read = (path) => readFileSync(path, 'utf8');
const squash = (text) => text.replace(/\s+/g, ' ');
const page = squash(read('resources/js/pages/Registration/Create.vue'));

test('a consultation with Auto off offers no "No doctor" card; OTC keeps it', () => {
    assert.match(
        page,
        /option\.value !== '' \|\| autoAssign\.value \|\| form\.visit_type === 'otc'/,
    );
});

test('doctor cards say free, waiting or no room whenever the server sends it, Auto on or off', () => {
    assert.match(page, /note: doctor\.free !== undefined \?/);
    assert.match(page, /chip: doctor\.free !== undefined \?/);
});

test('search results show the last visit at this branch, in the branch time zone', () => {
    assert.match(page, /'Last visit ' \+/);
    assert.match(page, /timeZone = props\.options\.branch\.timezone/);
    assert.match(page, /v-if="patient\.lastVisitAt"/);
    assert.match(
        read('resources/js/types/visit.ts'),
        /lastVisitAt\?: string \| null;/,
    );
});

test('the reason search is a clear box with a magnifier, and the empty Family box uses plain words', () => {
    const picker = squash(
        read('resources/js/components/visit/VisitReasonPicker.vue'),
    );
    const family = read('resources/js/components/patient/FamilyPanel.vue');

    assert.match(picker, /<svg v-if="chips" aria-hidden="true"/);
    assert.match(picker, /'More reasons · type to search'/);
    assert.match(picker, /border-foreground\/30 pl-9/);
    assert.doesNotMatch(picker, /Reason for visit \(other, optional\)/);
    assert.match(family, /No relatives linked yet\./);
});

// Rebuild page 2 (owner, 21 Dec 2026): the prototype's chosen patient card: a 40 px avatar, two grey counts, Change.
test('the chosen patient card is the prototype card: avatar, name, two counts, Change', () => {
    assert.match(
        page,
        /flex size-10 shrink-0 items-center justify-center rounded-full bg-\[#006ae0\]\/10 font-bold/,
    );
    assert.match(
        page,
        /rounded-\[10px\] bg-\[#f5f5f7\] px-2 py-1\.5 dark:bg-muted/,
    );
    assert.match(page, /@click="changePatient"/);
});

test('layout B: the chosen patient and their previous visits on the left, the form on the right', () => {
    assert.match(page, /'w-\[min\(1080px,calc\(100vw-24px\)\)\]'/);
    assert.match(
        page,
        /<div v-else class="flex flex-wrap items-start gap-3\.5">/,
    );
    assert.match(
        page,
        /aria-label="Chosen patient"\s+class="flex max-w-\[280px\] flex-\[1_1_240px\]/,
    );
    assert.match(page, /\/registration\/previous-visits\?patient_number=/);
    assert.match(
        page,
        /watch\(\(\) => form\.patient_number, loadPreviousVisits, \{ immediate: true \}\)/,
    );
    assert.match(page, /Previous visits here/);
    // Rebuild page 2: the prototype's count line under the heading; every visit is listed (no fold on a phone).
    assert.match(page, /\{\{ historyLine \}\}/);
    // The old "Check and register" list becomes one summary line beside Register.
    assert.match(page, /data-testid="register-visit-summary"/);
    assert.doesNotMatch(page, /4\. Check and register/);
    // Redesign round 2 (owner, 9 Dec 2026, layout B): Urgent and Not ready sit in the Visit card; the box is gone.
    assert.doesNotMatch(page, /Before you register/);
});
