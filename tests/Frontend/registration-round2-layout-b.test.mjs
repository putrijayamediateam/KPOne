import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Redesign round 2 (owner, 9 Dec 2026, layout B): the Registration board gets a light island and a full-height board.
const page = readFileSync(
    new URL('../../resources/js/pages/Registration/Index.vue', import.meta.url),
    'utf8',
);

test('a dark island on the tabs row shows the counter counts as shortcuts and carries Register visit', () => {
    const island = page.slice(
        page.indexOf('data-testid="registration-island"'),
        page.indexOf('</nav>'),
    );
    // On the view tabs row, at its right end.
    assert.ok(
        page.indexOf('<nav') <
            page.indexOf('data-testid="registration-island"'),
    );
    assert.ok(island.length > 0);
    assert.match(
        island,
        /ml-auto[^"]*rounded-\[26px\] bg-\[#1c1c1e\][^"]*dark:bg-\[#2c2c2e\]/,
    );
    assert.match(island, /@click="selectOperationalTab\(item\.tab\)"/);
    assert.match(island, /href="\/registration\/create"/);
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

test('the counts show once (no Today at a glance), helpful info starts folded and the board fills the screen', () => {
    assert.doesNotMatch(page, /Today at a glance/);
    assert.match(page, /const showPanel = ref\(false\);/);
    assert.match(
        page,
        /rounded-2xl bg-card shadow-card xl:min-h-\[calc\(100dvh-/,
    );
});
