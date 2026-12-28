import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 9 Dec 2026, page 115 Panel setup, layout B (owner pick): Panel setup hub header and tabs, the Panels
// list full width with counted pill tabs and an Edit button, then the claim message and self-pay methods side by side.
// Billing and Panel page 9 (owner, 28 Dec 2026): laid out like the prototype: All, Active and Archived buttons, Edit and
// Archive on each row, the claim message full width; the self-pay methods list is not repeated here (owner, 22 Dec).
const page = readFileSync(
    new URL(
        '../../resources/js/pages/PanelSettings/Index.vue',
        import.meta.url,
    ),
    'utf8',
);

test('Panel setup uses the hub header and tabs, not PageHeader', () => {
    assert.match(page, /Panel setup\s*<\/h1>/);
    assert.match(page, /<PanelHubTabs hub="setup" current="panels" \/>/);
    assert.doesNotMatch(page, /PageHeader/);
    assert.match(page, /<Head v-if="!backdrop" title="Panel setup" \/>/);
});

test('All, Active and Archived are buttons with their count, the chosen one marked', () => {
    assert.match(page, /v-if="counts\[item\.key\]"/);
    assert.match(page, /v-for="tier in panel\.priceTiers"/);
    assert.match(page, /:aria-pressed="tab === item\.key"/);
    assert.match(page, /go\(\{ tab: item\.key, page: 1 \}\)/);
});

test('each Panel row has Edit, and Archive that asks first or Restore', () => {
    assert.match(page, /:href="panel\.editUrl"/);
    assert.doesNotMatch(page, /menuFor/);
    assert.doesNotMatch(page, /•••/);
    assert.match(page, /archiving = panel/);
    assert.match(page, /<OperationalConfirmDialog/);
});

test('the claim message is full width and edited in a pop-up; no self-pay list', () => {
    assert.match(page, /<Textarea\s/);
    assert.match(page, /data-testid="claim-message"/);
    assert.doesNotMatch(page, /self-pay-methods/);
    assert.doesNotMatch(page, /SELF PAY/);
    assert.doesNotMatch(page, /rounded-\[26px\]/);
});
