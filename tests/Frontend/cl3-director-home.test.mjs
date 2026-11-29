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

    assert.match(dash, /Good (morning|afternoon)|greeting/);
});

test('My day swaps the generic cards for the dashboard and keeps the approvals desk', () => {
    assert.match(day, /<DirectorDashboard/);
    assert.match(day, /v-if="!directorHome"/);
    assert.match(day, /'directorHome'/);
});
