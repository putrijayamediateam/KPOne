import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// REG-10: the Coverage and Urgency toggles on Register Visit are 44 px tall below 1024 px (36 px on desktop).
const source = readFileSync(
    new URL(
        '../../resources/js/pages/Registration/Create.vue',
        import.meta.url,
    ),
    'utf8',
);

// Clean Look port (owner, 4 Dec 2026): Coverage is the demo's choice chips and Urgent is a tick row; both stay 44 px below 1024 px.
test('the Coverage choices, the Urgent pill and the Not ready tick row are 44 px below 1024 px', () => {
    // Owner, 7 Dec 2026: every pill choice slides (SlidingPill).
    assert.match(source, /const choiceClass = [^;]*min-h-11 [^;]*lg:min-h-8/);
    assert.equal(
        source.match(
            /choiceClass\(\s*form\.coverage_type ===\s*'(?:self_pay|panel)',?\s*\)/g,
        )?.length,
        2,
    );
    assert.match(source, /const checkRowClass =\s*'flex min-h-11 /);
    // Redesign round 2 (owner, 9 Dec 2026, layout B): Urgent is a Normal / Urgent pill, as on Edit visit.
    assert.match(
        source,
        /:aria-pressed="\s*form\.priority === option\.value\s*"\s*:class="\s*choiceClass\(\s*form\.priority === option\.value,?\s*\)\s*"/,
    );
    assert.match(
        source,
        /role="checkbox"\s*:aria-checked="form\.not_ready"\s*:class="checkRowClass"/,
    );
});
