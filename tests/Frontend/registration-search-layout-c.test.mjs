import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review (owner, 7 Dec 2026): the Registration search and filters use layout C, one soft card.
const board = readFileSync(
    new URL('../../resources/js/pages/Registration/Index.vue', import.meta.url),
    'utf8',
);

// Rebuild page 1 (owner, 21 Dec 2026): the prototype's board card (radius 18) holds the status pills, the search,
// the day pill and Filters.
test('search, day, filters and status pills sit in the prototype board card', () => {
    assert.match(board, /rounded-\[18px\] bg-white p-3\.5/);
    assert.match(board, /aria-label="Previous day"/);
    assert.match(board, /aria-controls="registration-filters"/);
    assert.match(board, /aria-label="Patient board status"/);
});

test('the filters and dates apply at once, as the prototype pills and date boxes', () => {
    assert.match(
        board,
        /const chooseFilter = \([\s\S]+?form\[key\] = value;\s+void search\(1\);/,
    );
    assert.match(
        board,
        /v-for="range in quickDates"[\s\S]+?@click="chooseDates\(range\)"/,
    );
    assert.match(board, /type="date"\s+aria-label="From"/);
    assert.match(board, /v-for="group in filterGroups"[\s\S]+?pillClass\(/);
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

test('the filters in use are named in the blue note, and Clear all sits in Filters', () => {
    assert.match(board, /Filtered board · counts follow the filters:/);
    assert.match(board, /\{\{ activeFilters\.join\(' · '\) \}\}/);
    assert.match(board, /@click="clearAll"/);
});

// Clinic operation (owner, 19 Dec 2026): the side column (helpful info) is gone, so the board is full width.
test('owner, 7 Dec 2026: the doctor pills sit in Filters, and there is no helpful info column', () => {
    const filters = board.slice(board.indexOf('id="registration-filters"'));
    assert.match(
        filters,
        /^[\s\S]{0,900}aria-label="Doctor"[\s\S]{0,300}>Doctor<\/span/,
    );
    assert.match(board, /\(form\.doctor_id !== '' \? 1 : 0\)/);
    assert.doesNotMatch(board, /showPanel/);
    assert.doesNotMatch(board, /id="registration-helpful-info"/);
});
