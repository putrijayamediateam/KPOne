import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review (owner, 7 Dec 2026): Check-in QR Links layout B with the time-left bar from C.
const page = readFileSync(
    'resources/js/pages/PublicCheckInLinks/Index.vue',
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('three columns: branches, the chosen QR with its history, then what to do with it', () => {
    assert.match(flat, /xl:grid-cols-\[220px_minmax\(0,1fr\)_300px\]/);
    assert.match(flat, /<nav v-if="byBranch\.length" aria-label="Branches"/);
    assert.match(flat, /aria-label="Use and change"/);
    // The counts are plain text, not a blue button look-alike.
    assert.doesNotMatch(page, /from-\[#007aff\]/);
});

test('the active QR shows days left with a bar, and the link with its code mostly hidden', () => {
    assert.match(flat, /data-testid="qr-time-left"/);
    assert.match(flat, /role="progressbar"/);
    assert.match(page, /days === 1 \? '1 day left' : `\$\{days\} days left`/);
    assert.match(
        page,
        /link\.status === 'active' && \(daysLeft\(link\) \?\? Infinity\) <= 14/,
    );
    assert.match(page, /`\$\{base\}#••••••••\$\{code\.slice\(-4\)\}`/);
    assert.doesNotMatch(page, /never\s+reaches server logs/);
});

test('Download names the real file type, the patient form opens in a new tab, Create shows only when needed', () => {
    assert.match(
        flat,
        />Download<\/span ><span :class="rowNoteClass">SVG ›<\/span>/,
    );
    assert.match(
        flat,
        /:href="current\.activeQr\.url" target="_blank" rel="noreferrer"/,
    );
    // Right side option C: settings-style rows with dividers, not stacked pills.
    assert.match(flat, /data-testid="qr-use-list"/);
    assert.match(flat, /data-testid="qr-change-list"/);
    assert.equal(flat.match(/class="divide-y divide-border\/70"/g)?.length, 2);
    assert.match(flat, /<Card v-if="branchesWithoutLink\.length">/);
    assert.match(page, /branchesWithoutLink\.value\.map/);
});
