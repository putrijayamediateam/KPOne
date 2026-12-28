// Classic only, CO-5: the Classic half of v2-panel-claim-show.test.mjs, kept when its V2 page was removed: every statement that
// read a deleted V2 file was removed and the remaining assertions are unchanged; tests are retitled for Classic.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const classic = read('resources/js/pages/PanelClaims/Show.vue');
const flat = (text) => text.replace(/[\s,()]/g, '');
const classicScript = classic.slice(
    classic.indexOf('const page = usePage();'),
    classic.indexOf('</script>'),
);
const classicTemplate = classic.slice(classic.indexOf('<template>'));

test('Classic claim page imports no V2 code', () => {
    assert.ok(!classic.includes('components/v2'));
    assert.ok(!classic.includes('usePanelClaimShow'));
    assert.ok(!classic.includes('panel-claims-v2'));
});

test('Classic claim page keeps its requests, payload keys and rules', () => {
    for (const text of [
        '/amount',
        '/submit',
        '/query',
        '/decision',
        '/payments',
        '/notes',
        '/remarks',
        '/documents',
        'expected_branch_id',
        'lock_version',
        'amount_sen',
        'reason',
        'confirm_over_invoice',
        'external_reference',
        'accepted_amount_sen',
        'idempotency_key',
        'received_date',
        'crypto.randomUUID()',
        'Enter a positive MYR claim amount with at most two decimals.',
        'Enter a positive MYR remittance with at most two decimals.',
    ]) {
        assert.ok(classic.includes(text), `Classic has ${text}`);
    }
});

test('Classic claim page keeps its wording', () => {
    const strings = [
        // Billing and Panel page 7 design C (owner, 28 Dec 2026): the patient row heads the details card; no Summary title; the claim and invoice numbers sit in the title line.
        'Invoice items',
        'Documents',
        'Payments',
        'Remarks',
        'Logs',
        // Page review 109 (owner, 8 Dec 2026): Billed to and Patient details became one Patient block.
        'Patient',
        // Billing and Panel page 7 (owner, 24 Dec 2026): the member reference is its own tile.
        'Member reference',
        'Created date',
        'Panel claim submission due date',
        'Received date',
        'Verification link',
        'View invoice',
        'Original subtotal (snapshot)',
        'Invoice adjustment (snapshot)',
        'Adjusted invoice total (snapshot)',
        'Claim-only adjustment (above invoice)',
        'Claimed amount',
        'Panel accepted',
        'Amount due',
        'No document added. JPG or PNG, up to 5 MB each.',
        'No payment added. Payments are recorded after the Panel accepts the claim.',
        'Copy link',
        'Copy message',
        'Download PDF',
        'Print claim pack',
        'Record portal submission',
        'Record a Panel query',
        'Record Panel decision',
        'Record Panel remittance',
        'Reason for changing the approved amount',
        'Panel portal reference (optional)',
        'Query details',
        'Decision details',
        'Date received',
        'Panel payment reference (optional)',
        'Save claim amount',
        'Save query',
        'Save Panel decision',
        'Save remarks',
        'Save note',
        'Add note',
        'recorded by mistake, not counted as received.',
        'claim-pack-error',
        'print-claim-pack',
    ];

    for (const text of strings) {
        const wanted = flat(text);
        assert.ok(
            flat(classicTemplate).includes(wanted) ||
                flat(classicScript).includes(wanted),
            `Classic has: ${text}`,
        );
    }
});

test('the next step and the actions follow the server flags, not the status text', () => {
    for (const flag of [
        'canSubmit',
        'canRecordQuery',
        'canRecordDecision',
        'canRecordPayment',
        'canEditAmount',
        'canEditRemarks',
    ]) {
        assert.ok(classic.includes(flag), `Classic uses ${flag}`);
    }
});

test('Classic claim page keeps Edit claim amount', () => {
    assert.ok(classic.includes('Edit claim amount'));
});

test('Classic claim page shows no Masked label', () => {
    assert.ok(!classic.includes('Masked'));
});

test('Classic claim page dialogs keep their required fields', () => {
    for (const label of [
        'amountReason',
        'queryNote',
        'decisionNote',
        'confirmAboveInvoice',
    ]) {
        assert.ok(classic.includes(`v-model="${label}"`));
    }
});
