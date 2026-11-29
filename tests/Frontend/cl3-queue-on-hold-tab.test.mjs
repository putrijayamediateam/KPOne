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
