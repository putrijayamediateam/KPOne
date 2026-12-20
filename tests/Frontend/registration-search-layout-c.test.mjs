import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review (owner, 7 Dec 2026): the Registration search and filters use layout C, one soft card.
const board = readFileSync(
    new URL('../../resources/js/pages/Registration/Index.vue', import.meta.url),
    'utf8',
);

test('search, day, doctors, filters and status pills sit in one soft card', () => {
    assert.match(
        board,
        /rounded-2xl bg-card p-3 shadow-card dark:ring-1 dark:ring-white\/10/,
    );
    assert.match(board, /role="group"\s+aria-label="Day"/);
    assert.match(board, /aria-controls="registration-filters"/);
    assert.match(board, /label="Patient board status"/);
});

test('the filters and dates apply at once, as sliding pills', () => {
    assert.match(
        board,
        /const chooseFilter = \([\s\S]+?form\[key\] = value;\s+void search\(1\);/,
    );
    assert.match(board, /@change="chooseDates"/);
    assert.match(
        board,
        /v-for="group in filterGroups"[\s\S]+?<SlidingPill \/>/,
    );
    assert.match(board, /aria-label="Doctor"[\s\S]+?<SlidingPill \/>/);
});

test('the day steps never pass the branch today, and a range goes back to today', () => {
    assert.match(board, /if \(next > today\) \{\s+return;\s+\}/);
    assert.match(
        board,
        /:disabled="\s*loading \|\| form\.date_from >= today\s*"/,
    );
    assert.match(
        board,
        /const backToToday = \(\) => chooseDates\(\{ from: today, to: today \}\);/,
    );
});

test('the filters in use are named in one line with Clear all', () => {
    assert.match(board, /Showing \{\{ activeFilters\.join\(' · '\) \}\}/);
    assert.match(board, /@click="resetFilters"/);
});

// Clinic operation (owner, 19 Dec 2026): the side column (helpful info) is gone, so the board is full width.
test('owner, 7 Dec 2026: the doctor pills sit in Filters, and there is no helpful info column', () => {
    const filters = board.slice(board.indexOf('id="registration-filters"'));
    assert.match(
        filters,
        /^[\s\S]{0,700}<span\s+class="text-\[13px\] text-muted-foreground"\s*>Doctor<\/span/,
    );
    assert.match(filters, /aria-label="Doctor"[\s\S]+?<SlidingPill \/>/);
    assert.match(board, /\(form\.doctor_id !== '' \? 1 : 0\)/);
    assert.doesNotMatch(board, /showPanel/);
    assert.doesNotMatch(board, /id="registration-helpful-info"/);
});
