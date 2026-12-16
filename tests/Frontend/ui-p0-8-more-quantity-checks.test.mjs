import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// UI-P0-8 (audit S-02): the refund amount and the treatment plan quantities, doses and durations are checked as
// the person types, with the server's own rules, and a bad value is never sent.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const refunds = read('resources/js/components/billing/ReceiptRefunds.vue');
const plan = read(
    'resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue',
);
const service = read('app/Domain/Visit/Billing/Services/RefundService.php');
const request = read('app/Http/Requests/SaveTreatmentPlanRequest.php');

test('the refund amount check uses the server words and blocks the send', () => {
    for (const words of [
        'Enter the amount given back.',
        'This is more than is left to refund on this receipt.',
    ]) {
        assert.ok(service.includes(words), `server still says: ${words}`);
        assert.ok(refunds.includes(`'${words}'`), `screen says: ${words}`);
    }

    assert.match(refunds, /amountProblem\(receipt\) !== ''/);
    assert.match(refunds, /afterCompletion && toSen\(f\.amount\) === null/);
    assert.match(refunds, /:aria-invalid="amountProblem\(receipt\) !== ''"/);
});

test('treatment plan quantities follow SaveTreatmentPlanRequest and Save stops on a red box', () => {
    assert.match(
        request,
        /'medicines\.\*\.quantity_ordered' => \['required', 'numeric', 'decimal:0,3', 'min:0\.001'/,
    );
    assert.match(
        request,
        /'services\.\*\.quantity_ordered' => \['required', 'numeric', 'decimal:0,3', 'min:0\.001'/,
    );
    assert.match(
        plan,
        /import \{ quantityProblem \} from '@\/lib\/quantity-check';/,
    );
    assert.match(plan, /if \(planProblem\(\)\) \{/);
    assert.equal(
        (plan.match(/data-testid="plan-quantity-problem"/g) ?? []).length,
        2,
    );
    assert.equal(
        (plan.match(/data-testid="plan-amount-problem"/g) ?? []).length,
        2,
    );
});
