import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 9 Dec 2026, page 114 Panel price changes, layout A (owner pick): Panel setup hub header and tabs, the
// inner tabs with a solid blue count, and a two-column propose form with the current price beside the fields.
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

test('the waiting count is a number on the pill, not text in the label', () => {
    assert.match(
        page,
        /label: 'Waiting for approval',\s*count: props\.waitingCount/,
    );
    assert.doesNotMatch(page, /Waiting for approval \(\$\{/);
    assert.match(page, /<OperationalTabs\s+variant="pill"/);
});

test('the propose form has two columns with the current price card beside the fields', () => {
    assert.match(page, /lg:grid-cols-\[minmax\(0,1fr\)_20rem\]/);
    const card = page.slice(page.indexOf('aria-label="Current Panel price"'));
    assert.ok(card.indexOf('data-testid="price-change-line"') > 0);
    assert.match(page, /<Input\s/);
    assert.match(page, /<Textarea\s/);
    assert.doesNotMatch(page, /variant="secondary"|rounded-\[22px\]/);
});
