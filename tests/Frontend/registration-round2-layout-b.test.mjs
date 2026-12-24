import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Redesign round 2 (owner, 9 Dec 2026, layout B): the Registration board gets a light island and a full-height board.
const page = readFileSync(
    new URL('../../resources/js/pages/Registration/Index.vue', import.meta.url),
    'utf8',
);

// Rebuild page 1 (owner, 21 Dec 2026): the prototype's five tiles (plain cards, not shortcuts) above the board, and
// Register visit is the blue button beside the status pills.
test('the prototype tiles sit above the board, and Register visit sits beside the pills', () => {
    const tiles = page.slice(
        page.indexOf('data-testid="registration-tiles"'),
        page.indexOf('<BranchesTodayPanel'),
    );
    assert.ok(tiles.length > 0);
    assert.doesNotMatch(page, /data-testid="registration-island"/);
    assert.match(tiles, /v-for="k in kpis"/);
    assert.match(page, /href="\/registration\/create"/);

    for (const label of [
        'Visits today',
        'Waiting now',
        'Average wait to doctor',
        'Not ready to call',
        'Sales so far today',
    ]) {
        assert.ok(page.includes(`label: '${label}'`), label);
    }
});

test('the counts show once (no Today at a glance) and there is no helpful info column', () => {
    assert.doesNotMatch(page, /Today at a glance/);
    assert.doesNotMatch(page, /showPanel/);
    assert.match(page, /rounded-\[18px\] bg-white p-3\.5/);
});
