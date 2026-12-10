import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 23 (owner, 8 Dec 2026, layout C): the first MC is issued from the page with a large live preview;
// later MCs show as a chain on a timeline, and Replace and Void use the same form in a dialog.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/MedicalCertificates/Index.vue',
        import.meta.url,
    ),
    'utf8',
);

test('the issue form is written once and shown on the page before the first MC, or in the dialog', () => {
    assert.match(
        page,
        /const \[DefineMcForm, ReuseMcForm\] = createReusableTemplate\(\);/,
    );
    assert.equal(page.match(/<ReuseMcForm \/>/g).length, 2);
    assert.match(
        page,
        /const inlineIssue = computed\([\s\S]*?props\.certificates\.canFirstIssue &&[\s\S]*?props\.certificates\.credentialVerified &&[\s\S]*?props\.certificates\.documents\.length === 0/,
    );
    assert.match(page, /v-if="inlineIssue"/);
    // The page form takes the branch and version shown on the page.
    assert.match(
        page,
        /if \(!open\.value\) \{\s*form\.expected_branch_id = props\.certificates\.branchId;\s*form\.lock_version = props\.certificates\.lockVersion;/,
    );
});

test('MCs show as a timeline with status badges and real buttons; dates in the preview use the app style', () => {
    assert.match(page, /data-testid="mc-timeline"/);
    assert.match(
        page,
        /current: 'Current',\s*replaced: 'Replaced',\s*void: 'Void'/,
    );
    assert.match(page, /<Button\s+v-if="certificates\.canPrint"\s+as-child/);
    assert.doesNotMatch(
        page,
        /class="rounded-md border px-3 py-2 text-sm underline"/,
    );
    assert.doesNotMatch(page, /\(\{\{ certificates\.branchTimezone \}\}\)/);
    assert.match(page, /formatDate\(form\.start_date\)/);
    assert.match(page, /formatDate\(form\.end_date\)/);
});

test('no outlined cards and no native selects; the void reasons are pills', () => {
    assert.doesNotMatch(page, /rounded-\[14px\] border/);
    assert.doesNotMatch(page, /<select\b/);
    assert.match(
        page,
        /role="radiogroup"\s*aria-labelledby="mc-change-reason-label"/,
    );
});
