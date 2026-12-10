import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 8 Dec 2026, page 113 Reverse a Panel payment, layout B (owner pick): hub header and tabs, one
// info card, the payments on the left and the chosen payment with its reverse form on the right.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/PanelPaymentCorrections/Index.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('the page sits in the Panel claims hub with no back button or page header', () => {
    assert.match(flat, /<h1 class="[^"]*" > Panel claims <\/h1>/);
    assert.match(page, /<PanelHubTabs hub="claims" current="reverse" \/>/);
    assert.doesNotMatch(page, /PageHeader|Back to Panel invoices/);
    assert.match(page, /data-testid="reverse-info"/);
});

test('the list marks the chosen payment and every payment shows its status', () => {
    assert.match(page, /lg:grid-cols-\[22rem_minmax\(0,1fr\)\]/);
    assert.match(page, /:aria-current="\s*keyOf\(payment\) === selectedKey/);
    assert.match(page, /'You recorded it'/);
    assert.match(page, /'Can reverse'/);
    assert.match(page, /status="reversed"/);
});

test('a new choice starts a clean form with a new key; a refusal keeps the key', () => {
    assert.match(
        page,
        /const resetForm = \(\) => \{[\s\S]*?form\.key = crypto\.randomUUID\(\);/,
    );
    assert.match(
        page,
        /selectedKey\.value = keyOf\(payment\);\s*resetForm\(\);/,
    );
    assert.match(page, /onError: \(\) => \{\s*focusOn/);
    assert.match(page, /<Textarea\s/);
    assert.doesNotMatch(page, /variant="secondary"|rounded-\[26px\]/);
});
