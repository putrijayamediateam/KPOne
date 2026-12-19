import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const card = read('resources/js/components/queue/RoomsTodayCard.vue');
const page = read('resources/js/pages/Queue/Index.vue');

test('the Rooms today card reads the existing read-only endpoint for the active branch and polls it', () => {
    assert.match(
        card,
        /\/queue\/rooms-today\?expected_branch_id=\$\{props\.branchId\}/,
    );
    assert.match(card, /setInterval\(\(\) => void read\(\), 10000\)/);
    assert.doesNotMatch(card, /router\.(post|put|patch|delete)/);
});

test('the card shows doctors, rooms, state and waiting counts, and an empty state', () => {
    assert.match(card, /Rooms today/);
    assert.match(
        card,
        /No doctor is rostered for consultations at this branch today\./,
    );
    assert.match(card, /No room chosen/);
    assert.match(card, /busy at another branch/);
});

// Clinic operation (owner, 19 Dec 2026): the right column is gone; each row shows its room next to the doctor.
test('the Queue board no longer shows the Rooms today card; the room shows on each row', () => {
    assert.doesNotMatch(page, /RoomsTodayCard/);
});
