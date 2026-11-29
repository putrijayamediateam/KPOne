import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/HR/Claims.vue', 'utf8');

test('who decides is a disclosure that starts closed below sm', () => {
    assert.match(page, /<details/);
    assert.match(page, /matchMedia\('\(min-width: 640px\)'\)/);
    assert.match(page, /min-h-11/);
});

test('the approvals tab says who decides, from the real rules', () => {
    assert.match(page, /data-test="who-decides"/);
    assert.match(page, /Nobody decides their own/);
    assert.match(page, /Only a Director approves an HR Manager's claim\./);
    assert.match(page, /claims\.approvals\.rules\.directorLevel/);
    assert.match(page, /No Director level is set\./);
    assert.match(page, /never the claimant or the person who approved it/);
});
