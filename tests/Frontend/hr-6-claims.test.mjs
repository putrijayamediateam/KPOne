import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

// HR-6 staff claims (owner 2026-11-06: "approve the HR-6 note with the defaults"; HR-PLAN 13.2 and 13.6, Daniel's
// early look folded in).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const files = {
    page: 'resources/js/pages/HR/Claims.vue',
    sheet: 'resources/js/components/hr/claims/ClaimSheet.vue',
    receipts: 'resources/js/components/hr/claims/ReceiptList.vue',
    dialog: 'resources/js/components/hr/claims/ClaimDialog.vue',
};
const source = Object.fromEntries(
    Object.entries(files).map(([k, p]) => [k, read(p)]),
);
const types = read('resources/js/components/hr/claims/types.ts');
const template = (key) => parse(source[key]).descriptor.template.content;
// The request logic moved into two composables shared with Version 2; the script is the page plus its composable.
const composables = {
    page: read('resources/js/composables/hr/useClaimsPage.ts'),
    sheet: read('resources/js/composables/hr/useClaimSheet.ts'),
};
const script = (key) =>
    parse(source[key]).descriptor.scriptSetup.content +
    (composables[key] ?? '');

test('the new page and components compile', () => {
    for (const [key, path] of Object.entries(files)) {
        assert.deepEqual(
            compileTemplate({ id: key, source: template(key), filename: path })
                .errors,
            [],
            path,
        );
    }
});

test('Approved and Paid are green, told apart by their words; waiting is amber and only Rejected is red', () => {
    assert.match(types, /approved: \{ label: 'Approved', tone: 'green' \}/);
    assert.match(types, /paid: \{ label: 'Paid', tone: 'green' \}/);
    assert.match(types, /waiting: \{ label: '[^']+', tone: 'amber' \}/);
    assert.equal((types.match(/tone: 'red'/g) ?? []).length, 1);
    assert.match(types, /`Paid \$\{row\.paid\.paidOn\}`/);
    assert.match(types, /`Ref\\u00a0••••\\u00a0\$\{row\.paid\.last4\}`/);
    assert.match(script('dialog'), /reversed\.reason/);
});

test('the New claim sheet: amount in RM with decimal input, help text, receipt rules and one submit', () => {
    const sheet = template('sheet');
    assert.match(sheet, />Amount \(RM\) \*<\/Label/);
    assert.match(sheet, /inputmode="decimal"/);
    assert.match(sheet, /For example 45\.60/);
    assert.match(sheet, /Do not write medical details here\./);
    assert.match(
        sheet,
        /Up to \{\{ maxReceipts \}\} receipts\. JPG, PNG or PDF, 5 MB\s+each\./,
    );
    assert.match(sheet, /'Uploading…'/);
    assert.match(script('sheet'), /forceFormData: true/);
    assert.match(script('sheet'), /copy_from: props\.from\.id/);

    for (const field of ['category_id', 'spent_on', 'amount', 'purpose']) {
        assert.match(sheet, new RegExp(`errors\\.${field}`), field);
    }
});

test('a claim the reader may not decide has no Approve or Reject; receipts have alt text and PDFs a tile', () => {
    const dialog = template('dialog');
    assert.match(
        script('dialog'),
        /free = computed\(\(\) => !props\.row\.refusal\)/,
    );
    assert.match(
        script('dialog'),
        /props\.canApprove && props\.row\.status === 'waiting' && free\.value/,
    );
    assert.match(
        script('dialog'),
        /props\.canPay && props\.row\.status === 'approved' && free\.value/,
    );
    assert.match(dialog, /v-if="decides"[\s\S]*data-test="claim-reject"/);
    assert.match(dialog, /v-if="pays"/);
    assert.match(dialog, /\{\{ row\.refusal \}\}/);
    assert.match(dialog, /data-test="claim-warnings"/);
    const receipts = template('receipts');
    assert.match(receipts, /v-if="thumbnails && r\.kind !== 'pdf'"/);
    assert.match(receipts, /:alt="r\.label"/);
    assert.match(receipts, /<FileText/);
    assert.match(dialog, /Send a new claim/);
});

test('one list with status pills, month totals in a pop-up, and every write sends an idempotency key', () => {
    const page = template('page');
    assert.doesNotMatch(page, /<Sheet|InfoDisclosure/);
    assert.match(page, /<PolicyTabs/);
    assert.match(page, /KPJaya pays\s+nothing/);
    assert.match(
        page,
        /<HrFormDialog\s+v-if="claims\.monthly"\s+v-model:open="monthOpen"/,
    );
    const s = script('page');
    assert.equal((s.match(/idempotency_key:/g) ?? []).length, 6);
    assert.equal((s.match(/expected_lock_version:/g) ?? []).length, 5);
    assert.match(script('sheet'), /idempotency_key: form\.key/);
});

test('Classic Record payment: no method is pre-picked, and Record payment stays off until the method and the reference are filled', () => {
    assert.doesNotMatch(composables.page, /method: 'bank_transfer'/);
    assert.match(composables.page, /method: ''/);
    assert.match(template('page'), /:confirm-disabled="payMissing !== ''"/);
    assert.match(template('page'), /:confirm-disabled-reason="payMissing"/);
    assert.match(composables.page, /'Pick how it was paid to continue\.'/);
    assert.match(composables.page, /'Enter the reference to continue\.'/);
    assert.match(
        composables.page,
        /payment\.method !== 'cash' && payment\.reference\.trim\(\) === ''/,
    );
    assert.match(composables.page, /method: payment\.method,/);
});

test('OperationalConfirmDialog: a disabled Confirm sends focus to the first field; an enabled Confirm is focused as before', () => {
    const dialog = read(
        'resources/js/components/ui/OperationalConfirmDialog.vue',
    );
    assert.match(dialog, /if \(props\.confirmDisabled\) \{/);
    assert.match(dialog, /content\?\.querySelector<HTMLElement>\(firstField\)/);
    assert.match(dialog, /\[role="combobox"\]:not\(\[disabled\]\)/);
    // The enabled path is unchanged: prevent Reka's default and focus Confirm.
    assert.match(
        dialog,
        /event\.preventDefault\(\);[\s\S]*?\(confirmButtonRef\.value\?\.\$el as HTMLElement \| undefined\)\?\.focus\(\);/,
    );
    assert.match(dialog, /:disabled="processing \|\| confirmDisabled"/);
});
