// The letter template pop-up. The Issue / Replace side panel left (owner, 31 Dec 2026): it is LetterForm.vue, checked in
// hr-10a-letters and hr-letters-layout-b.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = readFileSync(
    new URL('../../resources/js/pages/HR/Letters.vue', import.meta.url),
    'utf8',
);
const flat = source.replace(/\s+/g, ' ');
// Owner, 10 Dec 2026 (template panel, B): band, kind pills, English / Malay tabs over one group, sticky footer.
const tStart = flat.indexOf('<HrFormDialog v-model:open="tpl.open"');
const tplSheet = flat.slice(tStart, flat.indexOf('</HrFormDialog', tStart));

test('the template panel has a band, kind pills and English / Malay tabs', () => {
    assert.match(tplSheet, /label: 'Letter template'/);
    assert.match(tplSheet, /value: tpl.title \|\| 'Untitled template'/);
    assert.match(tplSheet, /data-test="template-type" > <SlidingPill \/>/);
    assert.doesNotMatch(tplSheet, /OperationalSelect/);
    assert.match(tplSheet, /data-test="template-language" > <SlidingPill \/>/);
    assert.match(tplSheet, /v-show="tplLang === 'en'"/);
    assert.match(tplSheet, /v-show="tplLang === 'bm'"/);
    assert.match(tplSheet, /v-if="tplLangHasError\(l.value\)"/);
});

test('Cancel and Save template sit in a sticky footer outside the form', () => {
    // Retire is a quiet link between the form and the footer (owner, 28 Dec 2026).
    assert.match(
        tplSheet,
        /<\/form> <template[^>]* #more[\s\S]*<\/template> <template #foot>/,
    );
    assert.match(tplSheet, /type="submit" form="template-form"/);
});
