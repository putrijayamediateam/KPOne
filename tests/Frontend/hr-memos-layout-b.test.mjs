// Page 93 Memos, layout B (owner, 9 Dec 2026): status pills over the memo list, the chosen memo in a blue card with
// "N of M read" and its actions, who hasn't read yet in two compact columns, and writing or replacing in a sheet.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/HR/Memos.vue');
const composable = read('resources/js/composables/hr/useMemosPage.ts');
const flat = page.replace(/\s+/g, ' ');

test('All memos: Published / Replaced / Withdrawn pills with blue counts replace the separate withdrawn card', () => {
    assert.match(flat, /data-test="memo-filter"/);
    assert.match(page, /\['published', 'Published'\]/);
    assert.match(page, /\['replaced', 'Replaced'\]/);
    assert.match(page, /\['withdrawn', 'Withdrawn'\]/);
    assert.match(page, /status === 'open' \|\| status === 'closed'/);
    assert.match(flat, /<span :class="pillBadge">\{\{ f.count \}\}<\/span>/);
    assert.match(flat, /v-for="m in shownManaged"/);
    assert.doesNotMatch(flat, /id="withdrawn-title"/);
    assert.match(flat, /data-test="memo-withdrawn"/);
    assert.match(flat, /every read is kept\./);
});

test('the chosen memo is a blue card with the read count, a bar and its actions', () => {
    assert.match(flat, /lg:grid-cols-\[20rem_minmax\(0,1fr\)\]/);
    assert.match(flat, /:class="\[blueCard, 'flex flex-col gap-3 p-5'\]"/);
    assert.match(
        flat,
        /data-test="memo-count" >\{\{ memo.read \}\} of \{\{ memo.expected \}\} read/,
    );
    assert.match(page, /width: `\$\{readPercent\(memo\)\}%`/);
    assert.match(
        flat,
        /data-test="memo-replace" @click="startPublish\(memo.id\)"/,
    );
    assert.match(
        flat,
        /:class="\[ghost, 'text-destructive'\]" @click="askWithdraw\(memo\)"/,
    );
});

test("who hasn't read yet is two compact columns without the repeated publish date", () => {
    assert.match(
        flat,
        /class="grid gap-x-4 sm:grid-cols-2" data-test="memo-not-yet"/,
    );
    assert.doesNotMatch(page, /p\.publishedOn/);
});

test('writing or replacing a memo happens in a sheet that closes after publishing', () => {
    assert.match(flat, /<Sheet v-model:open="form.open">/);
    assert.match(flat, /data-test="memo-write-open" @click="startPublish\(\)"/);
    assert.match(flat, /form.replaces \? 'Replace a memo' : 'Write a memo'/);
    assert.match(composable, /startPublish\(\);\s*form\.open = false;/);
    // The form is no longer readied (and opened) by visiting All memos.
    assert.doesNotMatch(page.split('</script>')[0], /watch\(/);
});

test('My memos: two panes, the memo in a blue card with the read steps and I have read this inside it', () => {
    assert.match(flat, /data-test="my-memos"/);
    assert.match(
        flat,
        /:class="\[blueCard, 'flex min-w-0 flex-col gap-3 p-5'\]"/,
    );
    assert.match(flat, /aria-label="Your read"/);
    assert.match(flat, /data-test="memo-acknowledge"/);
});
