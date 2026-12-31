import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

// HR-5a credential register (owner 2026-11-06: "approve the HR-5 note with the defaults"; HR-PLAN 12.2 and 12.6,
// Daniel's early look folded in).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const files = {
    page: 'resources/js/pages/HR/Credentials.vue',
    sheet: 'resources/js/components/hr/credentials/RecordSheet.vue',
    dialog: 'resources/js/components/hr/credentials/CredentialDialog.vue',
    roster: 'resources/js/pages/HR/Roster.vue',
    attendance: 'resources/js/pages/HR/Attendance.vue',
    masked: 'resources/js/components/hr/records/MaskedValue.vue',
};
const source = Object.fromEntries(
    Object.entries(files).map(([k, p]) => [k, read(p)]),
);
// The page's and the sheet's script now live in composables (setup only): read both.
source.page += read('resources/js/composables/hr/useCredentialsPage.ts');
source.sheet += read('resources/js/composables/hr/useCredentialRecordSheet.ts');
const template = (key) => parse(source[key]).descriptor.template.content;

test('the new page, components and changed pages compile', () => {
    for (const [key, path] of Object.entries(files)) {
        assert.deepEqual(
            compileTemplate({ id: key, source: template(key), filename: path })
                .errors,
            [],
            path,
        );
    }
});

// Owner, 29 Dec 2026 (HR rebuild page 10): the status words, tones and order are checked in hr-credentials-list.
test('My credentials: one button per row, the reference masked with an audited Show, and the MMC read-only', () => {
    const page = template('page');
    const dialog = template('dialog');
    assert.match(
        source.page,
        /card\?\.inForce === null\s*\? 'Add'\s*: card\?\.healthItem\s*\? 'Update'\s*: 'Renew'/,
    );
    assert.match(
        dialog,
        /<MaskedValue\s+v-if="own"[\s\S]*:url="`\/hr\/credentials\/records\/\$\{v\.record\.id\}\/show-reference`"/,
    );
    assert.match(
        source.masked,
        /props\.url \?\? `\/hr\/records\/\$\{props\.workerId\}\/show-value`/,
    );
    assert.match(page, /The Director updates this\./);
    assert.match(page, /Your role needs no credentials\./);
    assert.match(page, /Credentials are not set up yet\./);
    assert.match(dialog, /Opening a document is recorded\./);
});

test('the check: Accept and Reject only for someone who may decide, each asked once more', () => {
    assert.match(
        template('dialog'),
        /v-if="!own && item\.waiting && !item\.decideRefusal"[\s\S]*data-test="reject"[\s\S]*data-test="accept"/,
    );
    assert.match(
        template('page'),
        /'Accept this record\?'\s*: 'Reject this record\?'/,
    );
});

test('the sheet asks only Done or Not done and a date for a health item, with visible labels, and the file goes to the vault', () => {
    const sheet = template('sheet');
    assert.match(sheet, /Do not add test results or notes\./);
    assert.match(
        sheet,
        /<Label for="credential-health"[\s\S]{0,40}<span id="credential-health-label"\s*>Done or not done \*<\/span/,
    );
    assert.match(
        sheet,
        /<Label for="credential-issued">Issue date \*<\/Label>/,
    );
    assert.match(sheet, /accept="application\/pdf,image\/jpeg,image\/png"/);
    assert.match(sheet, /Kept in the staff file\./);
    assert.match(source.sheet, /forceFormData: true/);
    assert.match(
        template('page'),
        /seen\s+only\s+by\s+the\s+person\s+and\s+by\s+managers/,
    );
});

test('My roster and My attendance show the reminder line in words, linking to the page; nothing is sent', () => {
    for (const key of ['roster', 'attendance']) {
        assert.match(source[key], /credentialReminders\?: string\[\];/);
        assert.match(
            template(key),
            /data-test="credential-reminders"[\s\S]{0,200}href="\/hr\/credentials"/,
        );
    }
});
