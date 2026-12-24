import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const workspace = readFileSync(
    new URL(
        '../../resources/js/components/billing/BillingWorkspace.vue',
        import.meta.url,
    ),
    'utf8',
);

// Page 35 (owner pick, layout C): Manage payments only; Billing keeps its look.
test('Manage payments opens with one blue card: patient, Due now and the four receipt tiles', () => {
    const hero = workspace
        .split('data-testid="manage-hero"')[0]
        .split('<section')
        .at(-1);
    assert.match(hero, /v-if="manage"/);
    assert.match(hero, /linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);

    for (const label of ['Invoice total', 'Received', 'Reversed']) {
        assert.ok(workspace.includes(`label: '${label}'`), label);
    }

    assert.match(workspace, /'Refunds waiting for you'/);
    assert.match(workspace, /warn: manageStrip\.waitingForYou > 0/);
});

// Page review 34 (owner 2026-12-08): Billing's column is now a soft card too.
test('the summary floats right as a soft card on Manage, and Billing has a soft card column', () => {
    assert.match(
        workspace,
        /manage\s+\? 'space-y-4 xl:flow-root xl:\[&>\*:not\(\[data-testid=billing-financial-summary\]\)\]:mr-\[346px\]'\s+: 'grid items-start gap-3 sm:grid-cols-2 lg:col-start-1 sm:\[&>\*\]:col-span-2'/,
    );
    assert.match(
        workspace,
        /manage\s+\? 'rounded-2xl bg-card p-4 shadow-card xl:float-right xl:w-\[330px\] dark:ring-1 dark:ring-white\/5'\s+: 'rounded-\[18px\] bg-card p-4 [^']*sm:!col-span-1[^']*'/,
    );
});

test('receipts are soft rows on Manage, with the same print and reverse rules', () => {
    assert.match(
        workspace,
        /manage\s+\? 'rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white\/5'\s+: 'overflow-hidden rounded-\[18px\] bg-card [^']*sm:!col-span-1[^']*'/,
    );
    assert.doesNotMatch(workspace, /<table class="w-full text-left text-xs">/);
    assert.match(workspace, /'text-muted-foreground line-through'/);
});

test('Manage payments has no Done button; the back link returns to Billing', () => {
    assert.doesNotMatch(workspace, />Done<\/ActionLink/);
    assert.match(
        workspace,
        /<BackLink v-if="manage" :href="base" label="Billing" \/>/,
    );
});
