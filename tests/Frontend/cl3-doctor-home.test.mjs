import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const cards = readFileSync(
    'resources/js/components/spaces/DoctorCards.vue',
    'utf8',
);
const day = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');

test('the doctor cards carry the demo wording and empty states', () => {
    for (const t of [
        'My target',
        'Only you and your managers',
        'My patients right now',
        'Waiting for me now',
        'Waiting for me, longest first',
        'Nobody is waiting for you right now',
    ]) {
        assert.ok(cards.includes(t), t);
    }
});

test('My day mounts the doctor cards only when the server sends doctorHome', () => {
    assert.match(day, /<DoctorCards\s+v-if="doctorHome"/);
    assert.match(day, /'doctorHome'/);
});
