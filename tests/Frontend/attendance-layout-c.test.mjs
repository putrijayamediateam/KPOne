// Page review 80 (owner, 8 Dec 2026, layout C): the current letter in a blue card on top, earlier versions in one soft
// list, the notes in Helpful info and Void in a popup. The printed letter and its wording are not touched.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/Attendance/Index.vue', import.meta.url),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');
const slice = (from, to) =>
    page.slice(page.indexOf(from), page.indexOf(to, page.indexOf(from)));

test('the current letter sits in a blue card with print, replace and void', () => {
    const hero = slice('data-testid="attendance-current"', '</section>');
    assert.match(page, /aria-label="Current letter"/);
    assert.match(page, /bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);
    assert.match(hero, /current\.number/);
    assert.match(hero, /Print copy/);
    assert.match(hero, /compose\(current\)/);
    assert.match(hero, /voiding = current/);
    assert.match(page, /doc\.status === 'current'\s*\)\s*\?\?\s*null/);
});

test('earlier versions are one soft list with a status badge and no time zone name', () => {
    assert.match(page, /v-for="doc in earlier"/);
    assert.match(
        page,
        /rounded-2xl bg-card px-2 py-1 shadow-card dark:ring-1 dark:ring-white\/5/,
    );
    assert.match(page, /<StatusBadge/);
    assert.match(flat, /current \? 'Earlier versions' : 'Letters'/);
    assert.doesNotMatch(page, /\(\{\{ attendance\.timezone \}\}\)/);
    assert.doesNotMatch(page, /rounded-\[14px\] border bg-card/);
});

test('the long notes move into Helpful info and Void opens as a popup', () => {
    assert.match(page, /<HelpfulInfo :about="helpAbout" :tips="helpTips"/);
    assert.match(flat, /'Doctor-approved EN\/BM wording\.'/);
    assert.match(flat, /:open="!!voiding && !branchChanged"/);
    assert.doesNotMatch(page, /role="dialog"\s+aria-labelledby="void-title"/);
    assert.match(page, /title="No attendance documents issued\."/);
});
