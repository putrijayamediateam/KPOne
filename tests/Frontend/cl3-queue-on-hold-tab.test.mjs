import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Queue/Index.vue');

test('the On Hold tab sits between Serving Now and Consultation Completed with the server count', () => {
    assert.match(
        page,
        /value: 'serving',[\s\S]*?value: 'held',\s*label: 'On Hold',\s*count: live\.value\.heldCount \?\? 0,[\s\S]*?value: 'removed'/,
    );
});

test('On Hold is a view of the serving list: it asks the server for serving and shows only the rows on hold', () => {
    assert.match(page, /tab === 'held' \? 'serving'/);
    assert.match(
        page,
        /live\.value\.serving\.filter\(\(row\) => row\.isHeld\)/,
    );
    assert.match(page, /statusForTab\(activeTab\.value\)/);
});

test('the Serving Now tab and its list are unchanged (held consultations still appear there)', () => {
    assert.match(
        page,
        /if \(activeTab\.value === 'serving'\) \{\s*return live\.value\.serving;\s*\}/,
    );
});

test('"visible entries" is singular for one entry', () => {
    assert.match(page, /boardRows\.length === 1 \? 'entry' : 'entries'/);
});

test('Call next is not offered on the On Hold tab, which says why, and Resume points to the consultation page', () => {
    // Clinic operation (owner, 19 Dec 2026): the doctor's Call next and the branch board's Call next button sit beside the status pills; both stay off the On Hold tab.
    assert.match(
        page,
        /live\.scope === 'own' &&\s*live\.callNext &&\s*activeTab !== 'held'/,
    );
    assert.match(
        page,
        /live\.scope === 'branch' &&\s*live\.callNext &&\s*activeTab !== 'held'/,
    );
    assert.match(
        page,
        /Call next is not offered on this tab\. Choose Waiting to\s+call the next patient\./,
    );
    assert.match(
        page,
        /Resume a held consultation from its consultation\s+page\./,
    );
});
