import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

// PNL-MED-4 (owner, 15 Dec 2026): the Panel's own code beside each medicine line on the claim page.
test('the claim page shows the Panel code of a medicine line', () => {
    const page = read('resources/js/pages/PanelClaims/Show.vue');
    assert.match(page, /panelCode: string \| null;/);
    assert.match(page, /line\.panelCode/);
    assert.match(page, /navigator\.clipboard\.writeText\(line\.panelCode\)/);
});
