// Page 92 Letter, layout B (owner, 9 Dec 2026): a screen-only blue band like the Payslip (back arrow, title, Reference,
// Date and Status tiles, Print letter) above a paper that stays white in every theme. The printout is unchanged.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/HR/Letter.vue', import.meta.url),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('the band is screen-only, with the standard back arrow and the print button', () => {
    assert.match(flat, /<section class="print:hidden" :class="HERO"/);
    assert.match(page, /import BackLink from '@\/components\/BackLink.vue';/);
    assert.match(
        flat,
        /<BackLink :href=" letter.own \? '\/hr\/letters\?tab=mine' : '\/hr\/letters\?tab=issued' " label="Letters" \/>/,
    );
    assert.match(flat, />\s*Print letter\s*</);
    assert.doesNotMatch(page, /underline focus-visible/);
});

test('Reference, Date and Status tiles; Status turns red unless the letter is current', () => {
    assert.match(flat, /<dt class="text-xs text-white\/85">Reference<\/dt>/);
    assert.match(flat, /<dt class="text-xs text-white\/85">Date<\/dt>/);
    assert.match(flat, /data-test="letter-status-tile"/);
    assert.match(
        flat,
        /letter.status === 'current' \? '' : 'bg-\[#ff453a\]\/80 dark:bg-\[#ff453a\]\/55'/,
    );
    assert.match(
        page,
        /current: 'Current', replaced: 'Replaced', void: 'Void'/,
    );
});

test('the paper is a white soft sheet in every theme and still prints black on white', () => {
    assert.match(
        flat,
        /document-print hr-letter w-full max-w-\[210mm\][^"]*bg-white[^"]*text-\[#1b1b1f\][^"]*shadow-card/,
    );
    assert.match(
        flat,
        /print:bg-white print:text-black print:shadow-none print:ring-0/,
    );
    assert.doesNotMatch(flat, /rounded-md border bg-background/);
});
