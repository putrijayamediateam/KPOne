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

test('the Queue board shows the card only for branch scope, in the Call next column', () => {
    assert.match(
        page,
        /<RoomsTodayCard\s+v-if="live\.scope === 'branch'"\s+:branch-id="live\.branch\.id"/,
    );
});
