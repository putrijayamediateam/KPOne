import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const dash = readFileSync(
    'resources/js/components/spaces/DirectorDashboard.vue',
    'utf8',
);
const day = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');

test('the Director dashboard has every demo block and the owner wording', () => {
    for (const t of [
        'Money in',
        'Visits',
        'Today vs daily need',
        'Returning and new patients',
        'Still to come from Panels',
        'By branch',
        'Overall',
        'No target set',
    ]) {
        assert.ok(dash.includes(t), t);
    }

    // My day design A (31 Dec 2026): the greeting is at the top of the page, once.
    assert.match(dash, /Money and patients/);
    assert.doesNotMatch(dash, /Good (morning|afternoon)|greeting/);
    assert.match(day, /<DirectorDashboard/);
    assert.match(day, /'directorHome'/);
});
