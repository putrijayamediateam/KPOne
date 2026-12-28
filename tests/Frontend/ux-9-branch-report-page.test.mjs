import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Reports/BranchReport.vue');

// UX-9 (design debt DD-23). Changed 2026-12-28 (Reports ideas 7 to 11): the generic wide table is gone, so its checks on
// guessed number columns and the sticky first column went with it. Each report's own part is checked in
// reports-fixes-2026-12-28.test.mjs.
test('UX-9: the page holds no table of its own and folds the basis text', () => {
    assert.doesNotMatch(page, /<table\b|<OperationalTable/);
    // The basis text sits behind "How this is counted", closed by default (2026-12-28, Reports idea 12).
    assert.match(page, /<CountNotes :lines="notes" \/>/);
    assert.match(page, /\[\{ text: props\.basis \}\]/);
    const notes = read('resources/js/components/insights/CountNotes.vue');
    assert.match(
        notes,
        /<details[\s\S]*?How this is counted[\s\S]*?<\/details>/,
    );
    assert.doesNotMatch(notes, /<details[^>]*\bopen\b/);
});
