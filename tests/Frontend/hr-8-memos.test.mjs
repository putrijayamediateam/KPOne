import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

// HR-8 announcements and memos (owner, via B.E.R.N.I.S.S, 2026-11-10; design note docs/teams/hr/HR-8-DESIGN.md).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const files = {
    page: 'resources/js/pages/HR/Memos.vue',
    records: 'resources/js/pages/HR/Records.vue',
};
const source = Object.fromEntries(
    Object.entries(files).map(([k, p]) => [k, read(p)]),
);
// The request logic moved into composables shared with Version 2; the source is the file plus its composable.
source.records += read('resources/js/composables/hr/useRecordsPage.ts');
const template = (key) => parse(source[key]).descriptor.template.content;
// HR rebuild (owner, 31 Dec 2026): the write form and the not-yet list are components of the page.
const formSource = read('resources/js/components/hr/notices/MemoForm.vue');
const writeForm = parse(formSource).descriptor.template.content;
const notYetList = parse(
    read('resources/js/components/hr/notices/NotYetList.vue'),
).descriptor.template.content;
const script =
    parse(source.page).descriptor.scriptSetup.content +
    read('resources/js/composables/hr/useMemosPage.ts');

test('the new page and the changed page compile', () => {
    for (const [key, path] of Object.entries(files)) {
        assert.deepEqual(
            compileTemplate({ id: key, source: template(key), filename: path })
                .errors,
            [],
            path,
        );
    }
});

test('My memos: Open, the PDF link, then the one primary "I have read this", disabled until opened with a hint', () => {
    const page = template('page');
    assert.match(page, /title="No memos for you\."/);
    assert.match(page, /data-test="memo-open"/);
    assert.match(
        page,
        /:href="pdfUrl\(memo\.id\)"[\s\S]{0,300}@click="markPdfOpened\(memo\.id\)"/,
    );
    assert.match(page, /:disabled="\s*!ready\(memo\)/);
    assert.match(page, />I have read this|'I have read this'/);
    assert.match(page, /:aria-describedby="\s*ready\(memo\)\s*\?\s*undefined/);
    // The hint names the missing step.
    assert.match(script, /'Open the memo first\.' : 'Open the PDF first\.'/);
    // A memo with no PDF needs only the memo opened.
    assert.match(script, /!m\.hasPdf \|\| m\.pdfOpened/);
    // The text is asked for from the server (the open is recorded there) and shown as plain text.
    assert.match(script, /fetch\(`\/hr\/memos\/\$\{memo\.id\}\/open`/);
    assert.match(script, /'X-XSRF-TOKEN': csrf\(\)/);
    assert.match(source.page, /whitespace-pre-wrap/);
    assert.doesNotMatch(source.page, /v-html/);
    assert.match(
        page,
        /This memo was replaced by a newer memo\.\s+Please\s+read\s+the\s+newer\s+one\./,
    );
    assert.match(page, /This memo was replaced and no longer takes\s+reads\./);
    assert.match(page, /This memo is closed\. It no longer takes new reads\./);
    // Only an open, unread memo offers the button.
    assert.match(
        page,
        /v-if="\s*memo\.status === 'open'\s*&&\s*!memo\.acknowledgedOn\s*"/,
    );
    assert.doesNotMatch(source.page, /variant="default"/);
});

test('All memos: "N of M expected now have read", who hasn\'t as plain text with no red or ranking, and a withdrawal that keeps reads', () => {
    const page = template('page');
    assert.match(
        page,
        // Layout B (owner, 9 Dec 2026): "N of M read" with a thin bar on the memo card.
        /\{\{\s*memo\.read\s*\}\}\s+of\s+\{\{\s*memo\.expected\s*\}\}\s+read/,
    );
    assert.match(page, /label: 'Not read yet'/);
    assert.match(
        page,
        /:people="memo\.notYet"[\s\S]{0,200}data-test="memo-not-yet"/,
    );
    assert.match(notYetList, /p\.name[\s\S]{0,200}dots\(p\.role, p\.branch\)/);
    assert.doesNotMatch(notYetList, /danger|text-red|bg-red|destructive/);
    assert.match(
        page,
        /The\s+people\s+below\s+are\s+asked\s+to\s+read\s+the\s+newer\s+memo\./,
    );

    assert.match(writeForm, /data-test="memo-save"[\s\S]{0,200}Publish memo/);

    for (const label of ['Replace with a new memo', 'Withdraw']) {
        assert.match(page, new RegExp(`>\\s*${label}\\s*<`), label);
    }

    assert.match(page, /Every read already given is kept\./);
    assert.match(page, /title="No memos yet\."/);
    assert.match(
        page,
        /Its\s+replacement\s+was\s+withdrawn\s+on\s+\{\{\s*memo\.replacementWithdrawnOn\s*\}\};\s+this\s+memo\s+applies\s+again\./,
    );
});

test('The publish form: title hint, plain text with a count, audience with a live count, open until, replaces and an optional PDF', () => {
    const page = writeForm;
    assert.match(
        page,
        /Don't put a staff member's name, health\s+or\s+pay\s+in\s+the\s+title\./,
    );
    assert.match(page, /Plain text, \{\{ form\.body\.length \}\} of/);
    assert.match(page, /· none ticked = all/);
    assert.match(
        page,
        /v-for="o in options\.branches"[\s\S]*<StaffPicker[\s\S]*?noun="roles"/,
    );
    assert.match(
        page,
        /Branch and role ticked together means both must\s+match\./,
    );
    assert.match(
        page,
        // The count part is empty until the server has answered (no "checking…" text on the page).
        /Who will see this:\s*<span[^>]*>\{\{ audienceWords \}\}\{\{ aboutWords \}\}/,
    );
    assert.match(page, /title="Publish this memo\?"/);
    assert.match(page, /A published memo cannot be edited; to correct it/);
    assert.match(page, /@submit\.prevent="confirmPublish = true"/);
    assert.match(page, /:aria-pressed="\s*form\.branches\.includes/);
    assert.match(script, /\/hr\/memos\/audience\?/);
    assert.match(page, />Open until</);
    assert.match(page, /:min="options\.today"/);
    assert.match(page, />Replaces</);
    assert.match(page, /<DateField\s+id="memo-until"/);
    assert.match(
        page,
        /<FileChooseButton[\s\S]{0,200}accept="application\/pdf"/,
    );
    assert.doesNotMatch(page, /type="date"|type="file"/);
    assert.match(page, /PDF only, up to \{\{ options\.maxMb \}\} MB\./);
    assert.match(formSource, /class="[^"]*max-lg:min-h-11/);
});

test('My HR details links to the memos still to read, and every write sends an idempotency key', () => {
    const records = template('records');
    assert.match(records, /v-if="memosToRead"/);
    assert.match(records, /<Link href="\/hr\/memos">Open memos<\/Link>/);
    assert.match(source.records, /memosToRead\?: number;/);
    assert.equal((script.match(/idempotency_key:/g) ?? []).length, 3);
    assert.match(script, /expected_lock_version: memo\.lockVersion/);
    assert.match(script, /forceFormData: true/);
    assert.match(
        script,
        /errors\.value\.memo \?\? errors\.value\.records \?\? errors\.value\.audience/,
    );
});
