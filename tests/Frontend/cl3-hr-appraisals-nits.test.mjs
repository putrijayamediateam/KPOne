import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/HR/Appraisals.vue', 'utf8');

test('the open cycle is tinted in the cycle list', () => {
    assert.match(page, /appraisals\.cycle\?\.id === c\.id/);
    assert.match(page, /bg-primary\/10/);
});

test('Rate / Open sits on its own full-width row below 640 px', () => {
    assert.match(page, /flex-col items-stretch[^"]*sm:flex-row/);
    assert.match(page, /max-sm:w-full/);
});
