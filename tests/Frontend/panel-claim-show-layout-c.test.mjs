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

test('the title line uses the shared back button and the errors show as tints', () => {
    assert.match(
        show,
        /<BackLink\s+href="\/panel-claims"\s+label="Panel claims"/,
    );
    assert.match(show, /Panel claim \{\{ claim\.claimNo \}\}/);
    assert.doesNotMatch(
        show,
        /PageHeader|rounded-xl border bg-card|rounded-md border/,
    );
    assert.equal(show.match(/bg-destructive\/10/g)?.length, 2);
});

test('the blue top card holds the patient, the stages and the four amounts, and prints plain', () => {
    const hero = between('data-testid="claim-hero"', '<PanelClaimVersions');

    assert.match(hero, /rgba\(0,122,255,0\.16\)/);
    assert.match(hero, /dark:bg-\[linear-gradient/);
    assert.match(hero, /print:bg-none/);
    assert.match(hero, /claim\.patientName/);
    assert.match(hero, /<StatusBadge :status="claim\.status" \/>/);
    assert.match(hero, /<ClaimJourney\s+:status="claim\.status"/);
    assert.equal(hero.match(/bg-card\/70/g)?.length, 4);

    for (const amount of [
        'claim.claimAmountSen',
        'claim.acceptedAmountSen',
        'claim.paidAmountSen',
        'claim.amountDueSen',
    ]) {
        assert.ok(hero.includes(amount), `hero shows ${amount}`);
    }
});

test('the next step comes before the logs, and the logs are one timeline', () => {
    assert.ok(
        show.indexOf('data-testid="claim-next-step"') <
            show.indexOf('data-testid="claim-logs"'),
    );
    assert.match(show, /border-l-2 border-border/);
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
