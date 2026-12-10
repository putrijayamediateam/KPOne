// Owner, 10 Dec 2026 (side panels, A): the Issue / Replace letter panel follows the Open shifts panel: a blue band
// that follows the form, soft field groups, a non-bold language pill and a sticky Cancel / Issue letter footer.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = readFileSync(
    new URL('../../resources/js/pages/HR/Letters.vue', import.meta.url),
    'utf8',
);
const flat = source.replace(/\s+/g, ' ');
const start = flat.indexOf('<Sheet v-model:open="issue.open">');
const sheet = flat.slice(start, flat.indexOf('</Sheet>', start));

test('the issue panel opens with a blue band that follows the form', () => {
    assert.match(sheet, /data-test="issue-letter-band"/);
    assert.match(sheet, /bg-\[linear-gradient\(135deg,#0a84ff_0%/);
    assert.match(sheet, /\{\{ workerName \|\| 'Choose a staff file' \}\}/);
    assert.match(sheet, /Replaces \{\{ issue.replacesReference \}\}/);
    assert.match(sheet, /<SheetDescription class="sr-only">/);
});

test('fields sit in soft groups and the chosen language pill is not bold', () => {
    const groups = sheet.match(
        /class="flex flex-col gap-3 rounded-\[18px\] bg-muted\/50 px-4 py-3"/g,
    );
    assert.equal(groups?.length, 2);
    assert.doesNotMatch(sheet, /'font-semibold text-foreground'/);
});

test('Cancel and Issue letter sit in a sticky footer outside the form', () => {
    assert.match(
        sheet,
        /<\/form> <div class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3" data-test="issue-letter-foot"/,
    );
    assert.match(
        sheet,
        /class="min-h-11 flex-1" @click="issue.open = false" >Cancel/,
    );
    assert.match(
        sheet,
        /type="submit" form="letter-form" class="min-h-11 flex-\[2\]" :disabled="preview.text === null \|\| issue.processing"/,
    );
});

// Owner, 10 Dec 2026 (template panel, B): band, kind pills, English / Malay tabs over one group, sticky footer.
const tStart = flat.indexOf('<Sheet v-model:open="tpl.open">');
const tplSheet = flat.slice(tStart, flat.indexOf('</Sheet>', tStart));

test('the template panel has a band, kind pills and English / Malay tabs', () => {
    assert.match(tplSheet, /data-test="template-band"/);
    assert.match(tplSheet, /\{\{ tpl.title \|\| 'Untitled template' \}\}/);
    assert.match(tplSheet, /data-test="template-type" > <SlidingPill \/>/);
    assert.doesNotMatch(tplSheet, /OperationalSelect/);
    assert.match(tplSheet, /data-test="template-language" > <SlidingPill \/>/);
    assert.match(tplSheet, /v-show="tplLang === 'en'"/);
    assert.match(tplSheet, /v-show="tplLang === 'bm'"/);
    assert.match(tplSheet, /v-if="tplLangHasError\(l.value\)"/);
});

test('Cancel and Save template sit in a sticky footer outside the form', () => {
    assert.match(
        tplSheet,
        /<\/form> <div class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3" data-test="template-foot"/,
    );
    assert.match(
        tplSheet,
        /type="submit" form="template-form" class="min-h-11 flex-\[2\]"/,
    );
});
