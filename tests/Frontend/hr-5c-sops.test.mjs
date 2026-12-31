import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

// HR-5c SOPs (owner 2026-11-06: "approve the HR-5 note with the defaults"; HR-PLAN 12.2 and 12.6, Daniel's early look
// folded in).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const files = {
    page: 'resources/js/pages/HR/Sops.vue',
    records: 'resources/js/pages/HR/Records.vue',
};
const source = Object.fromEntries(
    Object.entries(files).map(([k, p]) => [k, read(p)]),
);
// The request logic moved into composables shared with Version 2; the source is the file plus its composable.
source.records += read('resources/js/composables/hr/useRecordsPage.ts');
const template = (key) => parse(source[key]).descriptor.template.content;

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

test('SOPs to read: an outline Open, then the one primary "I have read and understood", disabled until opened with a hint', () => {
    const page = template('page');
    assert.match(
        page,
        // Demo port: Open is a pill link (the outline look of the demo), still the recorded download.
        /<a\s+:href="openUrl\(sop\.versionId\)"[\s\S]{0,400}@click="markOpened\(sop\.versionId\)"/,
    );
    assert.match(page, /:disabled="\s*!isOpened\(sop\)/);
    assert.match(page, /I have read and understood/);
    assert.match(page, />Open the SOP first\.<\/span/);
    assert.match(page, /:aria-describedby="\s*isOpened\(sop\)/);
    assert.match(
        page,
        /Version\s+\{\{\s*sop\.version\s*\}\}\s+is\s+new\.\s+Please\s+read\s+it\s+again\./,
    );
    assert.match(
        page,
        /You\s+acknowledged\s+version\s+\{\{\s*sop\.earlier\.version\s*\}\}/,
    );
    assert.match(page, /Acknowledged on \{\{ sop\.acknowledgedOn \}\}\./);
    assert.match(page, /title="No SOPs for your role yet\."/);
    // One primary on the card: Open is outline, the acknowledgement is the default button.
    assert.doesNotMatch(page, /variant="default"/);
});

test('All SOPs: "N of M acknowledged", who hasn\'t as plain text with no red or ranking, outline actions and a withdrawal that keeps acknowledgements', () => {
    const page = template('page');
    assert.match(
        page,
        /\{\{ sop\.acknowledged \}\}\s+of\s+\{\{ sop\.audience \}\}\s*acknowledged/,
    );
    // HR rebuild (owner, 31 Dec 2026): the list is NotYetList, shared with Memos, under its own tab.
    assert.match(page, /label: 'Not acknowledged yet'/);
    assert.match(
        page,
        /:people="sop\.notYet"[\s\S]{0,100}who have not acknowledged version \$\{sop\.version\}/,
    );
    const list = read('resources/js/components/hr/notices/NotYetList.vue');
    assert.match(list, /p\.name[\s\S]{0,200}dots\(p\.role, p\.branch\)/);
    assert.doesNotMatch(list, /danger|text-red|bg-red|destructive/);
    // Page review 94 (owner, 9 Dec 2026): the date is the same on every row, so the list drops it.
    assert.doesNotMatch(page, /\bp\.publishedOn/);
    // Owner, 28 Dec 2026 (confirm pop-ups, design E): only the Withdraw pop-up is red.
    assert.doesNotMatch(source.page, /danger|text-red|bg-red/);
    assert.equal(source.page.match(/destructive/g)?.length, 1);

    assert.match(page, /data-test="sop-save"[\s\S]{0,300}Publish SOP/);

    for (const label of ['New version', 'Withdraw']) {
        assert.match(page, new RegExp(`>\\s*${label}\\s*<`), label);
    }

    assert.match(page, /Its versions and acknowledgements are kept\./);
    // Demo port: the who-hasn't list is always shown under the SOP, with a short line at 0 instead of an empty list.
    assert.match(page, /Everyone it is for has acknowledged it\./);
    assert.match(list, /v-if="!people\.length"/);
    assert.match(page, /title="No SOPs published yet\."/);
    assert.match(page, /accept="application\/pdf"/);
    assert.match(page, /PDF only, up to \{\{ sops\.options\.maxMb \}\} MB\./);
});

test('My HR details links to the SOPs still to read, and every write sends an idempotency key', () => {
    const records = template('records');
    assert.match(records, /v-if="sopsToRead"/);
    assert.match(records, /<Link href="\/hr\/sops">Open SOPs<\/Link>/);
    assert.match(source.records, /sopsToRead\?: number;/);
    const script =
        parse(source.page).descriptor.scriptSetup.content +
        read('resources/js/composables/hr/useSopsPage.ts');
    assert.equal((script.match(/idempotency_key:/g) ?? []).length, 3);
    assert.match(script, /expected_lock_version: sop\.lockVersion/);
    assert.match(script, /forceFormData: true/);
    // A stale page ("records") shows as well as an SOP refusal (Suresh, S1).
    assert.match(
        script,
        /const failure = computed\(\(\) => errors\.value\.sop \?\? errors\.value\.records\)/,
    );
    assert.equal((source.page.match(/errors\.sop/g) ?? []).length, 0);
    // The roles use the shared list by group (owner, 31 Dec 2026).
    assert.match(source.page, /<StaffPicker[\s\S]*?noun="roles"/);
});
