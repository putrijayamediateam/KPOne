import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Settings rebuild (owner, 31 Dec 2026): one card per branch with its QR and days left; View holds the actions.
const page = readFileSync(
    'resources/js/components/settings/CheckInLinks.vue',
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('one card per branch, also a branch without a link', () => {
    assert.match(flat, /v-for="x in groups"/);
    assert.match(page, /props\.branches\.map\(\(b\) => b\.name\)/);
    assert.match(flat, /Patients cannot check in by QR at this branch\./);
});

test('the active QR shows days left with a bar, and the link with its code mostly hidden', () => {
    assert.match(flat, /Days remaining/);
    assert.match(flat, /role="progressbar"/);
    assert.match(page, /l\.status === 'active' && left\(l\) <= 14/);
    assert.match(page, /`••••••••\$\{l\.activeQr\.url\.slice\(-4\)\}`/);
    // The full link is never written on the page.
    assert.doesNotMatch(page, /\{\{[^}]*activeQr\.url/);
});

test('View holds every action; the patient form opens in a new tab; Create shows only without a link', () => {
    for (const action of [
        'Download',
        'Copy link',
        'Rotate link',
        'Revoke link',
        'Print poster',
    ]) {
        assert.ok(page.includes(action), action);
    }

    assert.match(
        flat,
        /:href="g\.now\.activeQr\.url" target="_blank" rel="noreferrer"/,
    );
    assert.match(
        flat,
        /<Button v-if="x\.now"[\s\S]*?>View<\/Button[\s\S]*?<div v-else[\s\S]*?>Create link<\/Button/,
    );
});
