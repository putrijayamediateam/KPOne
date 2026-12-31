// Memos in the look of the HR prototype (owner, 31 Dec 2026), which replaces layout B of 9 Dec: status pills over one
// table, a memo in a pop-up with its reads and actions, and a write form beside a live preview.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8').replace(
        /\s+/g,
        ' ',
    );
const page = read('resources/js/pages/HR/Memos.vue');
const form = read('resources/js/components/hr/notices/MemoForm.vue');
const composable = read('resources/js/composables/hr/useMemosPage.ts');

test('All memos: a pill with a count for every status, over one table', () => {
    assert.match(
        page,
        /\{ value: 'all', label: 'All', count: all.value.length/,
    );
    assert.match(page, /'open', 'closed', 'replaced', 'withdrawn'/);
    assert.match(page, /data-test="memo-filter"/);
    assert.match(page, /v-for="memo in shown"/);
    assert.match(page, /:class="memo.id === chosen && 'row-chosen'"/);
    assert.match(page, /every read is kept\./);
});

test('a managed memo opens in a pop-up with its read count, Replace and a red Withdraw', () => {
    assert.match(page, /data-test="managed-memo"/);
    assert.match(
        page,
        /data-test="memo-count" >\{\{ chip\(memo\).text \}\} · \{\{ memo.read \}\} of \{\{ memo.expected \}\} read/,
    );
    assert.match(
        page,
        /data-test="memo-replace" @click="startPublish\(memo.id\)"/,
    );
    assert.match(page, /:class="HR_LINK.red" @click="askWithdraw\(memo\)"/);
});

test("a manager's own open is recorded only when they press Memo; a reader's when the memo opens", () => {
    assert.match(
        page,
        /if \(mine.value && [^)]*\) \{ void openMemo\(m, true\)/,
    );
    assert.match(page, /value === 'memo' && managed.value/);
});

test('writing or replacing a memo is a blue-card pop-up with a live preview that closes after publishing', () => {
    assert.match(page, /data-test="memo-write-open" @click="startPublish\(\)"/);
    assert.match(form, /form.replaces \? 'Replace a memo' : 'Write a memo'/);
    assert.match(form, /form.title.trim\(\) \|\| 'Untitled memo'/);
    assert.match(form, /data-test="memo-audience-count"/);
    assert.match(form, /data-test="memo-preview"/);
    assert.match(form, /'PDF attached'/);
    assert.match(form, /type="submit" form="memo-form"/);
    assert.match(composable, /startPublish\(\); form\.open = false;/);
});
