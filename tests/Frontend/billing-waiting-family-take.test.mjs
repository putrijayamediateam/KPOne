import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { parse } from '@vue/compiler-sfc';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const source = read('resources/js/components/billing/BillingWorkspace.vue');
const { descriptor } = parse(source);
const template = descriptor.template.content.replace(/\s+/g, ' ');
const script = descriptor.scriptSetup.content;
const types = read('resources/js/types/billing.ts');

test('Waiting to pay: shown only when the server sent the list, read only, with queue number and short name', () => {
    assert.match(
        template,
        /v-if="billing\.waitingToPay"[^>]*aria-labelledby="billing-waiting-heading"/,
    );
    assert.match(
        template,
        /Waiting to pay · \{\{ billing\.waitingToPay\.total \}\}/,
    );
    assert.match(template, /row\.queueNumber \?\? '—'/);
    assert.match(template, /\{\{ row\.patient \}\}/);
    // Rows link to the patient's own billing page; the current visit is not a link.
    assert.match(template, /row\.billingUrl && !row\.current/);
    assert.match(
        template,
        /:aria-current="\s?row\.current \? 'page' : undefined\s?"/,
    );
    assert.match(template, /data-testid="billing-waiting-to-pay"/);
});

test('Waiting to pay: the prop is typed as optional and nullable, and only a short name travels', () => {
    assert.match(types, /waitingToPay\?: \{[\s\S]*?\} \| null;/);
    assert.match(
        types,
        /patient: string;\s+billingUrl: string \| null;\s+current: boolean;/,
    );
    assert.doesNotMatch(
        types.slice(types.indexOf('waitingToPay')),
        /^[\s\S]{0,400}patientNumber/,
    );
});

test('Family bill available: only when the existing family link is present, and it only opens the Family bill page', () => {
    assert.match(
        template,
        /v-if="billing\.familyBillUrl"[^>]*data-testid="billing-family-card"/,
    );
    assert.match(template, /Family bill available/);
    assert.match(
        template,
        /<ActionLink :href="billing\.familyBillUrl"[^>]*>Open family bill<\/ActionLink\s*>/,
    );
});

test('Take button: appears once a method is chosen and reuses the existing payment entry, no new payment path', () => {
    assert.match(
        template,
        // Page review 34: the button sits deeper in the blue card, so the formatter may wrap the condition.
        /v-if=" ?billing\.can\.pay && form\.method && dueNowText ?"/,
    );
    assert.match(
        template,
        /data-testid="billing-take-payment" @click="startPayment"/,
    );
    assert.match(
        template,
        /Take RM \{\{ dueNowText \}\} \{\{ billing\.methods\.find\( ?\(m\) => m\.code === form\.method,? ?\)\s*\?\.name\s*\}\}/,
    );
    // The handler is the one that already existed: it prefills the due amount and opens the same entry dialog.
    assert.match(
        script,
        /const startPayment = \(\) => \{\s+if \(!form\.amount && dueNowText\.value\) \{\s+form\.amount = dueNowText\.value;\s+\}\s+openEntry\('payment'\);\s+\};/,
    );
    // Still exactly one place posts a payment, with the same body and retry key.
    assert.equal((script.match(/\/payments`/g) ?? []).length, 1);
    assert.match(script, /idempotency_key: paymentKey/);
    assert.match(script, /amount_sen: sen/);
});

test('Take button: Record new payment, Propose Panel and Request pay later stay as they were', () => {
    assert.match(template, /data-testid="billing-pay-with-record"/);
    assert.match(template, /Propose Panel responsibility/);
    assert.match(template, /openEntry\('panel'\)/);
    assert.match(template, /Request pay later/);
});

test('Complete Visitation is an outline button while a due amount remains and filled once due is zero (class only)', () => {
    assert.match(
        template,
        /v-if="!manage && billing\.can\.complete" class="h-12 w-full rounded-\[14px\] text-\[15px\] font-semibold" :variant=" billing\.invoice && billing\.invoice\.state\.due_now > 0 \? 'outline' : 'default' " :disabled="busy" @click="completionOpen = true"/,
    );
});

test('the amount on the Take button is the server due figure', () => {
    assert.match(
        script,
        /const dueNowText = computed\(\(\) =>\s+props\.billing\.invoice\s+\? \(props\.billing\.invoice\.state\.due_now \/ 100\)\.toFixed\(2\)\s+: '',\s+\);/,
    );
});
