import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Redesign round 2 (owner, 9 Dec 2026, layout B): the Registration board gets a light island and a full-height board.
const page = readFileSync(
    new URL('../../resources/js/pages/Registration/Index.vue', import.meta.url),
    'utf8',
);

// Clinic operation (owner, 19 Dec 2026, from the prototype): the island becomes count tiles above the board, each a
// shortcut to its status tab, and Register visit is the blue button beside the status pills.
test('count tiles above the board show the counter counts as shortcuts, and Register visit sits beside the pills', () => {
    const tiles = page.slice(
        page.indexOf('data-testid="registration-tiles"'),
        page.indexOf('<BranchesTodayPanel'),
    );
    assert.ok(tiles.length > 0);
    assert.doesNotMatch(page, /data-testid="registration-island"/);
    assert.match(tiles, /@click="selectOperationalTab\(item\.tab\)"/);
    assert.match(page, /href="\/registration\/create"/);
    assert.match(
        page,
        /v-if="canCreate && !onBoard && !\(isQrIntake && qrIntakes\)"/,
    );

    for (const label of [
        'Waiting',
        'With doctors',
        'At dispensary',
        'To bill',
    ]) {
        assert.ok(page.includes(`label: '${label}'`), label);
    }
});

test('the counts show once (no Today at a glance), there is no helpful info column and the board fills the screen', () => {
    assert.doesNotMatch(page, /Today at a glance/);
    assert.doesNotMatch(page, /showPanel/);
    assert.match(
        page,
        /rounded-2xl bg-card shadow-card xl:min-h-\[calc\(100dvh-/,
    );
});
