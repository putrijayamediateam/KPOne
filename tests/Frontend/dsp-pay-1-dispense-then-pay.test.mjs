import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// DSP-PAY-1 (owner, 14 Dec 2026): dispense, then pay, on one page. The bill is built when dispensing completes,
// one button confirms it and opens the payment, Complete Visitation opens once nothing is due, and the
// Registration board's Dispensing and Awaiting billing rows open the page where that work happens.
const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const loose = (text) => text.replace(/\s+/g, ' ');
const workspace = loose(
    read('resources/js/components/billing/BillingWorkspace.vue'),
);
const board = loose(
    read('resources/js/components/patient-board/PatientBoard.vue'),
);
const controller = loose(read('app/Http/Controllers/DispensaryController.php'));

test('completing dispensing builds the draft through the existing builder, and a refusal is left to Build invoice', () => {
    assert.match(
        controller,
        /\$this->buildBill\(\$request->user\(\), \$dispensaryCase->visit, \$builder\);/,
    );
    assert.match(
        controller,
        /if \(! \$actor->can\('billing\.build\.branch'\)\) \{ return; \}/,
    );
    assert.match(
        controller,
        /\$builder->build\(\$actor, \$visit, \['expected_branch_id' => \$visit->branch_id\]\);/,
    );
    assert.match(
        controller,
        /catch \(ValidationException\|HttpExceptionInterface\)/,
    );
});

test('confirming the bill finalises it and then opens the same payment entry; paying in full opens Complete Visitation', () => {
    assert.match(
        workspace,
        // Clinic operation (owner, 20 Dec 2026): when the patient can pay now, Confirm bill opens "Dispense and pay" first.
        /const confirmBill = \(\) => canDispensePay\.value \? \(payOpen\.value = true\) : post\(`\$\{invoiceBase\.value\}\/finalize`, \{\}, \(\) => \{/,
    );
    assert.match(
        workspace,
        /startPayment\(\); \} else \{ openCompletionWhenPaid\(\); \}/,
    );
    assert.match(
        workspace,
        /idempotency_key: paymentKey, \}, openCompletionWhenPaid, \);/,
    );
    assert.match(
        workspace,
        /!props\.manage && props\.billing\.can\.complete && props\.billing\.invoice\?\.state\.due_now === 0 \) \{ completionOpen\.value = true;/,
    );
    // the follow-up runs only after a successful request, once busy is cleared
    assert.match(
        workspace,
        /busy\.value = false; if \(succeeded\) \{ after\?\.\(\); \}/,
    );
});

test('a Dispensing row opens its dispensary and an Awaiting billing row opens the payment page; completed rows keep history', () => {
    const registrationRows = loose(
        read('resources/js/components/patient-board/RegistrationBoardRows.vue'),
    );

    for (const rows of [board, registrationRows]) {
        assert.match(
            rows,
            /const rowWork = \(row: PatientBoardRow\): string \| null => \(row\.can\.openDispensary && row\.dispensaryUrl\) \|\| \(row\.awaitingBilling && row\.billingUrl\) \|\| null;/,
        );
        assert.match(rows, /if \(work\) \{ router\.visit\(work\); return; \}/);
    }

    assert.match(board, /router\.visit\(row\.historyUrl\)/);

    // Clinic operation (owner, 19 Dec 2026): on the Registration board every other row opens the visit pop-up,
    // which carries Visit details (the history page).
    assert.match(
        registrationRows,
        /dialogRow\.value = row; dialogOpen\.value = true;/,
    );
    assert.match(
        registrationRows,
        /class="board-grid cursor-pointer[^"]*border-t/,
    );
    assert.match(
        read('resources/js/pages/Registration/Index.vue'),
        /awaitingBilling: visit\.awaitingBilling,/,
    );
});
