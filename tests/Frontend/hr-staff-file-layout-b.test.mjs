// Page review, page 88 (owner, 9 Dec 2026): the staff file in layout B: the staff list, the file and a side rail.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const file = read('resources/js/pages/HR/StaffFile.vue');
const docs = read('resources/js/components/hr/records/DocumentList.vue');
const flat = file.replace(/\s+/g, ' ');

test('three areas: list, file and rail from 1280 px; file and rail from 1024 px; on a phone the rail comes before the section', () => {
    assert.match(file, /class="file-layout /);
    assert.match(file, /grid-template-areas: 'head' 'rail' 'body' 'list';/);
    assert.match(
        file,
        /grid-template-areas: 'head rail' 'body rail' 'list list';/,
    );
    assert.match(
        file,
        /grid-template-areas: 'list head rail' 'list body rail';/,
    );

    for (const area of ['list', 'head', 'rail', 'body']) {
        assert.match(file, new RegExp(`file-${area}-area`));
    }
});

test('the back button stays and the sections are sliding pills, not underline tabs', () => {
    assert.match(file, /← Staff files/);
    assert.match(flat, /aria-label="Staff file sections"/);
    assert.match(flat, /<SlidingPill remember="hr-staff-file-tabs" \/>/);
    assert.match(flat, /@click="selectTab\(t\.value\)"/);
    assert.doesNotMatch(file, /<OperationalTabs/);
});

test('the rail: a blue summary card, the attention reasons as jump buttons, and helpful info', () => {
    assert.match(file, /data-test="file-summary"/);
    assert.match(file, /linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);
    assert.match(file, /:label="w\.statusLabel"/);
    assert.match(file, /bg-warning\/10/);
    assert.doesNotMatch(file, /border-warning/);
    assert.match(flat, /v-for="reason in file\.attention"/);
    assert.match(flat, /@click="selectTab\(attentionTab\(reason\)\)"/);
    assert.match(file, /reason\.startsWith\('Bank'\)/);
    assert.match(
        file,
        /<HelpfulInfo :about="fileHelpAbout" :tips="fileHelpTips" \/>/,
    );
});

test('a document row opens the document from anywhere in it, in a new tab; Remove stays a button', () => {
    assert.match(
        docs,
        /import \{ openRow \} from '@\/composables\/useRowLink';/,
    );
    assert.match(
        docs.replace(/\s+/g, ' '),
        /openRow\( \$event, canOpen \? `\/hr\/records\/\$\{workerId\}\/documents\/\$\{d\.id\}` : null, true, \)/,
    );
    assert.match(docs, /canOpen \? 'cursor-pointer hover:bg-muted\/60' : ''/);
    assert.match(docs, /data-test="remove-document"/);
    assert.doesNotMatch(docs, /rounded-xl border bg-card/);
});
