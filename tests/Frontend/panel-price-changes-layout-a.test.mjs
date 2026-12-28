import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 9 Dec 2026, page 114 Panel price changes, layout A (owner pick): Panel setup hub header and tabs, the
// inner tabs with a solid blue count, and a two-column propose form with the current price beside the fields.
// Billing and Panel page 9 (owner, 28 Dec 2026): laid out like the prototype: Waiting and Decided buttons, one table,
// and proposing in a pop-up with the current price under the Panel and the charge.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/PanelPriceChanges/Index.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('the page sits in the Panel setup hub with no page header', () => {
    assert.match(flat, /<h1 class="[^"]*" > Panel setup <\/h1>/);
    assert.match(page, /<PanelHubTabs hub="setup" current="prices" \/>/);
    assert.doesNotMatch(page, /PageHeader/);
});

test('the waiting count is a number on the button, not text in the label', () => {
    assert.match(page, /label: 'Waiting', count: props\.waitingCount/);
    assert.doesNotMatch(page, /Waiting \(\$\{/);
    assert.match(page, /:aria-pressed="tab === item\.id"/);
});

test('the propose form is a pop-up with the current price card inside it', () => {
    assert.match(flat, /<Dialog v-if="canPropose" :open="proposing"/);
    const card = page.slice(page.indexOf('aria-label="Current Panel price"'));
    assert.ok(card.indexOf('data-testid="price-change-line"') > 0);
    assert.match(page, /<Input\s/);
    assert.match(page, /<Textarea\s/);
    assert.doesNotMatch(page, /variant="secondary"/);
});
