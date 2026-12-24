import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 34 (owner, 8 Dec 2026): Patient billing in layout C. The patient, Due now and the way of paying sit in
// one blue card; the counter picks Cash or Non-cash first, then the non-cash type.
const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const loose = (text) => text.replace(/\s+/g, ' ');
const workspace = loose(
    read('resources/js/components/billing/BillingWorkspace.vue'),
);
const billTo = read('resources/js/components/billing/InvoiceBillTo.vue');
const hero = workspace.slice(
    workspace.indexOf('data-testid="billing-hero"'),
    workspace.indexOf('data-testid="billing-waiting-to-pay"'),
);
// Patient Billing design A (owner, 24 Dec 2026): the way of paying, Take and Complete sit in one bar at the bottom.
const bar = workspace.slice(workspace.indexOf('data-testid="billing-pay-bar"'));

test('the blue card holds the four figures and Due now; the way of paying sits under it, on Billing only', () => {
    assert.match(
        workspace,
        /<section v-if="!manage" class="[^"]*bg-\[linear-gradient\(150deg,#0a66e4,#2b8bff\)\][^"]*" data-testid="billing-hero"/,
    );

    for (const label of ['Invoice total', 'Paid', 'Panel', 'Pay later']) {
        assert.match(hero, new RegExp(`label: '${label}'`));
    }

    assert.match(hero, /data-testid="billing-due-now-hero"/);
    assert.match(bar, /data-testid="billing-pay-with"/);
    assert.match(bar, /Pay with/);
    // The figures show once: the old summary rows stay on Manage payments only.
    assert.match(workspace, /<dl v-if="manage" class="billing-summary-grid/);
});

// Clinic operation (owner, 20 Dec 2026, from the prototype): one equal icon tile per payment method (Cash first),
// and Pay later as the last tile; the methods still come from Settings › Payment methods.
test('every payment method is one icon tile, Cash first, with Pay later last', () => {
    const script = read('resources/js/components/billing/BillingWorkspace.vue');
    assert.match(
        script,
        /const cashMethods = computed\(\(\) => props\.billing\.methods\.filter\(\(m\) => m\.cash\)\);/,
    );
    assert.match(
        script,
        /const payTiles = computed\(\(\) => \[\s*\.\.\.cashMethods\.value,\s*\.\.\.nonCashMethods\.value,\s*\]\);/,
    );
    assert.match(bar, /data-testid="billing-pay-tiles"/);
    assert.match(bar, /v-for="method in payTiles"/);
    assert.match(
        bar,
        /data-testid="billing-pay-later-tile" @click="openEntry\('deferment'\)"/,
    );
});

test('the next step is the big button in the bottom bar: Build invoice, then Confirm bill and take, then Complete', () => {
    assert.match(
        bar,
        /data-testid="billing-hero-build" @click="post\(`\$\{base\}\/build`\)" >Build invoice</,
    );
    assert.match(
        bar,
        // DSP-PAY-1 (owner, 14 Dec 2026): Finalize and Take are one button; Finalize invoice stays for a role that cannot take payment.
        /data-testid="billing-hero-finalize" @click="confirmBill" >\{\{ billing\.can\.payNext && dueNowText !== '0\.00' \? `Confirm bill and take RM \$\{dueNowText\}` : 'Finalize invoice' \}\}</,
    );
    assert.match(bar, />Complete Visitation<\/Button/);
    // Once an invoice exists the invoice card only refreshes the draft.
    assert.match(
        workspace,
        /v-if="billing\.can\.build && billing\.invoice" class="flex flex-wrap gap-2 border-t p-3"/,
    );
    assert.doesNotMatch(workspace, />Finalize Invoice</);
});

test('soft cards and plain words: no bordered columns, no grey labels, no jargon lines', () => {
    const columns = workspace.slice(
        workspace.indexOf('data-testid="billing-columns"'),
        workspace.indexOf('data-testid="billing-inline-forms"'),
    );
    assert.doesNotMatch(columns, /rounded-\[14px\] border bg-card/);
    assert.doesNotMatch(
        workspace,
        /Registration coverage is not financial approval/,
    );
    assert.doesNotMatch(workspace, /Patient \/ Visit/);
    assert.doesNotMatch(billTo, /existing patient recipient presentation/);
    assert.match(workspace, /data-testid="billing-bill-to-card"/);
    // The right column waits for an invoice on Billing; Manage payments is unchanged.
    assert.match(workspace, /<aside v-if="manage \|\| billing\.invoice"/);
});
