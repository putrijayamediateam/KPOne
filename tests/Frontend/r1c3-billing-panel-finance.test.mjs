import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const billingPath = 'resources/js/components/billing/BillingWorkspace.vue';
const workPath = 'resources/js/pages/FinancialWork/Index.vue';
const billing = read(billingPath);
const work = read(workPath);

const assertTemplateCompiles = (path, source) => {
    const descriptor = parse(source, { filename: path }).descriptor;
    const result = compileTemplate({
        id: `test-${path.replaceAll(/\W/g, '-')}`,
        filename: path,
        source: descriptor.template?.content ?? '',
    });

    assert.deepEqual(result.errors, []);
};

test('Panel and Finance work queues compile with operational table and action semantics', () => {
    assertTemplateCompiles(workPath, work);
    assert.match(work, /<OperationalTable/);
    // Billing and Panel build, page 2 (prototype): Panel rows say "Over your limit", "Approved" or who proposed it.
    assert.match(work, /Over your limit/);
    assert.match(work, /<ActionLink[\s\S]*?>\s*Review\s*<\/ActionLink>/);
    assert.match(work, /variant="secondary"/);
    assert.doesNotMatch(work, /<a[\s>]/);
    // Billing and Panel build, page 2 (prototype): the Panel list's patient is an underlined link to the bill.
    assert.match(work, /<Link[\s\S]*?text-primary underline/);
    // Page 117 layout A (owner, 10 Dec 2026): the table has a column per invoice part, counted from PARTS.
    assert.match(work, /:columns="columnCount"/);
    // Billing and Panel build, page 1 (prototype): amounts sit left in their columns, like the prototype's table.
    assert.match(work, /class="whitespace-nowrap tabular-nums"/);
});

test('Billing and Completed Visit compile with distinct read-only and governed settlement presentation', () => {
    assertTemplateCompiles(billingPath, billing);
    assert.match(billing, /Read-only Visit record/);
    assert.match(billing, /Outstanding Receivable/);
    assert.match(billing, /Settle Outstanding Balance/);
    assert.match(
        billing,
        /This governed settlement is separate from the\s+completed Visit record\./,
    );
    assert.match(billing, /isCompleted\s*\?\s*'Settle Outstanding Balance'/);
    assert.match(billing, /v-if="!manage && billing\.can\.complete"/);
    assert.doesNotMatch(billing, /<select[\s>]/);
});

test('Billing hierarchy uses shared controls without raw underlined operational navigation', () => {
    assert.match(
        billing,
        /<BackLink\s+v-else-if="billing\.backLink"\s+:href="billing\.backLink\.href"/,
    );
    assert.match(billing, /<OperationalTabs/);
    assert.match(billing, /<BillingChargeRows v-else :lines="lines"/);
    assert.match(billing, /<OperationalSelect[\s\S]*label="Payment method"/);
    assert.match(billing, /<OperationalSelect[\s\S]*label="Verified Panel"/);
    assert.match(billing, /<StatusBadge :status="billing\.invoice\.status"/);
    assert.match(billing, /variant="destructive"/);
    assert.doesNotMatch(billing, /underline/);
});
