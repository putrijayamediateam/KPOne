import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const memos = readFileSync('resources/js/pages/HR/Memos.vue', 'utf8');
const sops = readFileSync('resources/js/pages/HR/Sops.vue', 'utf8');

test('memos explain how reading works, from the real rules', () => {
    assert.match(memos, /data-test="memo-how-reading-works"/);
    assert.match(memos, /Opening is recorded/);
    assert.match(memos, /Withdrawing a memo keeps every read\./);
});

test('SOPs explain the acknowledgement, from the real rules', () => {
    assert.match(sops, /data-test="sop-your-acknowledgement"/);
    assert.match(sops, /You acknowledge once for each version\./);
    assert.match(sops, /Withdrawing an SOP keeps every version/);
});
