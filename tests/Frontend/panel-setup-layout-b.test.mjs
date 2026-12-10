import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 9 Dec 2026, page 115 Panel setup, layout B (owner pick): Panel setup hub header and tabs, the Panels
// list full width with counted pill tabs and an Edit button, then the claim message and self-pay methods side by side.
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
    assert.match(page, /<Head title="Panel setup" \/>/);
});

test('the Panel tabs show their count as a badge on the pill', () => {
    assert.match(page, /<OperationalTabs\s+variant="pill"/);
    assert.match(page, /count: counts\[item\.key\] \|\| undefined/);
    assert.doesNotMatch(page, /\(\{\{ counts\[item\.key\] \}\}\)/);
});

test('each Panel row has an Edit button and the switch, no duplicate menu', () => {
    assert.match(page, /:href="panel\.editUrl"/);
    assert.doesNotMatch(page, /menuFor/);
    assert.doesNotMatch(page, /•••/);
    assert.match(page, /role="switch"/);
});

test('claim message and self-pay sit side by side below the list', () => {
    assert.match(page, /lg:grid-cols-\[minmax\(0,1\.7fr\)_minmax\(0,1fr\)\]/);
    assert.match(page, /<Textarea\s/);
    assert.match(page, /data-testid="self-pay-methods"/);
    assert.doesNotMatch(page, /SELF PAY/);
    assert.doesNotMatch(page, /rounded-\[26px\]/);
    assert.doesNotMatch(page, /isDirty \? 'secondary'/);
});
