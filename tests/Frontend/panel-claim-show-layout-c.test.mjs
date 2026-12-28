// Page review 109, layout C (owner, 8 Dec 2026): the Panel claim page puts the patient, the claim's stages and its four
// amounts in one blue top card; the details sit below, with the next step above the logs. Download PDF prints it plain.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const show = readFileSync(
    new URL('../../resources/js/pages/PanelClaims/Show.vue', import.meta.url),
    'utf8',
);
const between = (from, to) => show.slice(show.indexOf(from), show.indexOf(to));

// Billing and Panel rebuild page 7 (owner, 24 Dec 2026): the claim is a pop-up over the Claims list, laid out like the
// prototype: a Claim stages card with four grey tiles, a Next step card whose buttons open centred pop-ups, then the
// summary and invoice items; documents, payments, remarks, logs and issued packs on the right.
test('the claim opens as a pop-up over the Claims list, with a close button and tinted errors', () => {
    assert.match(
        show,
        /<BoardDialogFrame close-href="\/panel-claims" width="1180px">/,
    );
    assert.match(show, /<ClaimsList v-bind="list" backdrop \/>/);
    assert.match(show, /Panel claim \{\{ claim\.claimNo \}\}/);
    assert.match(show, /aria-label="Close"/);
    assert.doesNotMatch(
        show,
        /PageHeader|rounded-xl border bg-card|rounded-md border/,
    );
    assert.equal(show.match(/bg-destructive\/10/g)?.length, 3);
});

test('the blue Amount due card holds the status, the stages and the four amounts', () => {
    const hero = between(
        'data-testid="claim-hero"',
        'data-testid="claim-next-step"',
    );

    // Design C (owner, 28 Dec 2026): the blue Amount due card on the right.
    assert.match(hero, /Amount due from Panel/);
    assert.match(hero, /<ClaimJourney[^>]*\binverse\b/);
    assert.match(hero, /<StatusBadge :status="claim\.status" \/>/);
    assert.match(hero, /<ClaimJourney\s+:status="claim\.status"/);

    for (const amount of [
        'claim.claimAmountSen',
        'claim.acceptedAmountSen',
        'claim.paidAmountSen',
        'claim.amountDueSen',
    ]) {
        assert.ok(hero.includes(amount), `hero shows ${amount}`);
    }
});

test('the next step comes before the logs, and each step opens its form in a pop-up', () => {
    assert.ok(
        show.indexOf('data-testid="claim-next-step"') <
            show.indexOf('data-testid="claim-logs"'),
    );
    assert.match(show, /@click="openForm = step\.key"/);

    for (const key of [
        'submit',
        'query',
        'decision',
        'remit',
        'amount',
        'remarks',
        'note',
    ]) {
        assert.match(show, new RegExp(`openForm === '${key}'`), key);
    }
});

test('the forms use the shared fields', () => {
    for (const model of [
        'amount',
        'submissionReference',
        'queryReference',
        'acceptedAmount',
        'decisionReference',
        'remittanceAmount',
        'remittanceReference',
    ]) {
        assert.match(show, new RegExp(`<Input\\s+v-model="${model}"`), model);
    }

    for (const model of [
        'amountReason',
        'queryNote',
        'decisionNote',
        'remarksText',
        'noteText',
    ]) {
        assert.match(
            show,
            new RegExp(`<Textarea\\s+v-model="${model}"`),
            model,
        );
    }
});
