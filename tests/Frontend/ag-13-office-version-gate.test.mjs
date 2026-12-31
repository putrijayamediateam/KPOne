import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const page = read('resources/js/pages/Agents/Office.vue');

test('Classic keeps the original office: no version switch, its agent pop-up at every width', () => {
    assert.doesNotMatch(page, /useUiVersion|isV2/);
    assert.match(page, /<HrFormDialog/);
});
