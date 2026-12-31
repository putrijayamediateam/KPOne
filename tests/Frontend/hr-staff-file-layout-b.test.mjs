// Staff files rebuilt from the owner's HR prototype (29 Dec 2026): the people on the left, everything about the chosen one on
// the right. It replaces layout B of 9 Dec 2026.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const file = read('resources/js/pages/HR/StaffFile.vue');
const docs = read('resources/js/components/hr/records/DocumentList.vue');
const flat = file.replace(/\s+/g, ' ');

test('the file sits beside the list of people, with no side rail', () => {
    assert.match(flat, /<StaffFilesFrame :files="files"/);
    assert.match(flat, /:current="w\.id"/);
    assert.doesNotMatch(file, /file-rail|grid-template-areas|<Sheet/);
});

test('the back button stays and the sections are sliding pills, not underline tabs', () => {
    assert.match(file, /← Staff files/);
    assert.match(flat, /aria-label="Staff file sections"/);
    assert.match(flat, /<SlidingPill remember="hr-staff-file-tabs" \/>/);
    assert.match(flat, /@click="selectTab\(t\.value\)"/);
    assert.doesNotMatch(file, /<OperationalTabs/);
});

test('the blue card: status, tiles and the attention reasons as jump buttons; no helpful info', () => {
    assert.match(file, /data-test="file-summary"/);
    assert.match(file, /linear-gradient\(135deg,#072a66,#0b4fb8_60%,#1b72ec\)/);
    assert.match(flat, /\{\{ w\.statusLabel \}\}/);
    assert.match(flat, /v-for="t in file\.tiles"/);
    assert.match(flat, /v-for="reason in file\.attention"/);
    assert.match(flat, /@click="selectTab\(attentionTab\(reason\)\)"/);
    assert.match(file, /reason\.startsWith\('Bank'\)/);
    assert.doesNotMatch(file, /<HelpfulInfo/);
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
