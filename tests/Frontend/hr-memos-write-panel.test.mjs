// Owner, 10 Dec 2026 (side panels, A): the Write / Replace memo panel follows the Open shifts panel: a blue band
// that follows the form (title, who will see it, open until, replaces, PDF), soft groups and a sticky footer.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const flat = readFileSync(
    new URL('../../resources/js/pages/HR/Memos.vue', import.meta.url),
    'utf8',
).replace(/\s+/g, ' ');
const start = flat.indexOf('<Sheet v-model:open="form.open">');
const sheet = flat.slice(start, flat.indexOf('</Sheet>', start));

test('the memo panel opens with a blue band that shows who will see it', () => {
    assert.match(sheet, /data-test="memo-band"/);
    assert.match(sheet, /\{\{ form.title \|\| 'Untitled memo' \}\}/);
    assert.match(
        sheet,
        /data-test="memo-band"[\s\S]*data-test="memo-audience-count"[\s\S]*<section/,
    );
    assert.match(sheet, />PDF attached</);
    assert.match(sheet, /<SheetDescription class="sr-only"/);
});

test('fields sit in three soft groups, without fixed greys', () => {
    const groups = sheet.match(
        /class="flex flex-col gap-3 rounded-\[18px\] bg-muted\/50 px-4 py-3"/g,
    );
    assert.equal(groups?.length, 3);
    assert.doesNotMatch(sheet, /#86868b|#3a3a3c|#f8f8fa/);
    assert.doesNotMatch(sheet, /plain text, up to/);
});

test('Cancel and Publish memo sit in a sticky footer outside the form', () => {
    assert.match(
        sheet,
        /<\/form> <div class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3" data-test="memo-foot"/,
    );
    assert.match(
        sheet,
        /type="submit" form="memo-form" class="min-h-11 flex-\[2\]"/,
    );
});
