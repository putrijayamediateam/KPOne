import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// UI-P0-10 (audit S-08): a retry key is made once per attempt and kept until the write goes through, so a
// retry after a slow or failed request is recognised by the server instead of acting twice.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('Send for check keeps its retry key until it succeeds', () => {
    const show = read('resources/js/pages/Dispensary/Show.vue');
    assert.match(show, /sendForCheckKey \?\?= crypto\.randomUUID\(\);/);
    assert.match(show, /\(\) => \(sendForCheckKey = null\)/);
    assert.doesNotMatch(show, /retry_key: crypto\.randomUUID\(\)/);
});

test('a copy reprint keeps its key per copy until it succeeds', () => {
    const copies = read('resources/js/components/billing/IssuedCopies.vue');
    assert.match(copies, /reprintKeys\[copy\.publicId\] \?\?=/);
    assert.match(copies, /delete reprintKeys\[copy\.publicId\];/);
    assert.doesNotMatch(copies, /idempotency_key: crypto\.randomUUID\(\)/);
});
