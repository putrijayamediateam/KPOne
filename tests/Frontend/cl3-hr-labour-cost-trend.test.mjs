import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/HR/LabourCost.vue', 'utf8');

test('the three-month trend is labelled a management report and never shows zero for a month with no pay run', () => {
    assert.match(page, /data-test="labour-cost-trend"/);
    assert.match(page, /Management report/);
    assert.match(page, /No pay recorded/);
    assert.match(page, /nothing, not RM 0\.00/);
});
