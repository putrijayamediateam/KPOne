import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const card = read('resources/js/components/inventory/SupplierClaims.vue');
const page = read('resources/js/pages/Inventory/SupplierInvoices.vue');
const words = read('resources/js/lib/supplier-claims.ts');

test('STK-74: the bill page shows a claim chip, an Open claims filter and the claims card', () => {
    assert.match(
        page,
        /import SupplierClaims from '@\/components\/inventory\/SupplierClaims\.vue'/,
    );
    assert.match(page, /data-testid="claim-chip"/);
    assert.match(page, /data-testid="claims-filter"/);
    assert.match(page, /Open claims \{\{ invoices\.claimCount \}\}/);
    assert.match(page, /:can-claim="invoices\.canClaim"/);
    assert.match(page, /claims: claims \? '1' : undefined/);
});

test('STK-74: the four statuses and the five reasons, in plain words', () => {
    for (const label of [
        'Claim open',
        'Claim sent',
        'Credit note received',
        'Claim closed',
    ]) {
        assert.ok(words.includes(`'${label}'`), label);
    }

    for (const label of [
        'Short delivery',
        'Damaged goods',
        'Wrong item',
        'Over-charged',
        'Other',
    ]) {
        assert.ok(card.includes(`label: '${label}'`), label);
    }
});

test('STK-74: actions are outline pill buttons, never text links, and only for Finance', () => {
    for (const id of [
        'open-claim',
        'claim-sent',
        'claim-credit-note',
        'claim-close',
    ]) {
        assert.match(
            card,
            new RegExp(`variant="outline"[\\s\\S]{0,120}data-testid="${id}"`),
            id,
        );
    }

    assert.match(card, /rounded-full/);
    assert.doesNotMatch(card, /<a\s/);
    assert.match(
        card,
        /v-if="canClaim && !live && bill\.status !== 'rejected'"/,
    );
    assert.match(card, /v-if="canClaim && claim\.status !== 'closed'"/);
});

test('STK-74: amounts only for cost holders; opening a claim may hold the bill; KPJaya sends nothing', () => {
    assert.match(card, /v-if="showAmounts"/);
    assert.match(card, /amount: props\.showAmounts/);
    assert.match(card, /data-testid="claim-hold"/);
    assert.match(card, /hold: props\.holdable && opening\.hold/);
    assert.match(card, /KPJaya sends nothing/);
    assert.match(
        card,
        /\/inventory\/supplier-claims\/\$\{claim\.publicId\}\/\$\{stepping\.step\}/,
    );
});
