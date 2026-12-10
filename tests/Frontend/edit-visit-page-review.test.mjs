import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review (owner, 7 Dec 2026): Edit visit layout B.
const read = (path) => readFileSync(path, 'utf8');
const squash = (text) => text.replace(/\s+/g, ' ');
const edit = squash(read('resources/js/pages/Registration/Edit.vue'));
const show = read('resources/js/pages/Registration/Show.vue');

test('Edit visit sits over the blurred visit page, drawn from the visit it already has', () => {
    assert.match(edit, /import\('@\/pages\/Registration\/Show\.vue'\)/);
    assert.match(
        edit,
        /<VisitDetails :visit="visit" :attendance-copies="\[\]" backdrop \/>/,
    );
    assert.match(
        show,
        /<Head v-if="!backdrop" :title="visit\.visitNumber" \/>/,
    );
});

test('layout B: the patient and the changes so far on the left, the form on the right', () => {
    assert.match(edit, /lg:grid-cols-\[250px_minmax\(0,1fr\)\]/);
    assert.match(edit, /aria-label="Visit being edited"/);
    assert.match(edit, /data-testid="edit-visit-changes"/);
    assert.match(edit, /was \{\{ change\.was \}\}/);
    assert.match(edit, /data-testid="edit-visit-summary"/);
    assert.match(edit, /Undo all/);
    assert.doesNotMatch(
        edit,
        /Hide helpful info|showInfo|About this page|Edit registered Visit/,
    );
});

test('the same chips, doctor cards and reason box as Register visit; "No doctor" only for OTC', () => {
    assert.match(edit, /choiceClass\(form\.visit_type === value\)/);
    assert.match(edit, /choiceClass\(form\.coverage_type === value\)/);
    assert.match(edit, /choiceClass\(form\.priority === value\)/);
    assert.match(
        edit,
        /role="radiogroup" aria-labelledby="assigned-doctor-label"/,
    );
    assert.match(
        edit,
        /form\.visit_type === 'otc' \? \[ \{ value: '' as number \| '', name: 'No doctor'/,
    );
    assert.match(
        edit,
        /<VisitReasonPicker v-if="visit\.visitReasons\.structured\.length" chips/,
    );
    assert.match(edit, />Save visit<\/Button/);
    assert.match(edit, /><Link :href="visitUrl">Cancel<\/Link>/);
});
