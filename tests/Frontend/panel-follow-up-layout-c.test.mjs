import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

// Page review 8 Dec 2026, page 107: the owner chose layout C for the Panel claim follow-up list.
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const page = readFileSync(
    resolve(root, 'resources/js/pages/PanelClaims/FollowUp.vue'),
    'utf8',
);

test('the follow-up list sits in the Panel claims hub with the same header', () => {
    assert.match(page, /<PanelHubTabs hub="claims" current="follow-up" \/>/);
    assert.match(page, />\s*Panel claims\s*<\/h1>/);
    assert.doesNotMatch(page, /Back to Panel Claims/);
    assert.doesNotMatch(page, /#c2185b|#e0457f|#7a2bd1|border-dashed/);
});

test('the blue top card shows the count, the longest wait on page 1 and the follow-up days', () => {
    assert.match(page, /data-testid="follow-up-hero"/);
    assert.match(
        page,
        /props\.claims\.currentPage === 1 \? props\.claims\.data\[0\] : undefined/,
    );
    assert.match(page, /Follow up after/);
});

test('Panel pills slide, and each row links once and shows the wait against the limit', () => {
    assert.match(page, /<SlidingPill \/>/);
    assert.match(page, /:aria-pressed="chosenPanel === option\.value"/);
    assert.equal((page.match(/:href="claim\.showUrl"/g) ?? []).length, 1);
    assert.match(page, /limit \{\{ claim\.followUpDays \}\}/);
    assert.match(page, /Math\.min\(\s*100,/);
    assert.doesNotMatch(page, /router\.(post|patch|put|delete)\(/);
});
