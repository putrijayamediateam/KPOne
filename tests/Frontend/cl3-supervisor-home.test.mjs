import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const cards = readFileSync(
    'resources/js/components/spaces/SupervisorCards.vue',
    'utf8',
);
const desk = readFileSync(
    'resources/js/components/spaces/SupervisorDesk.vue',
    'utf8',
);
const day = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');

test('the supervisor cards carry the demo blocks', () => {
    for (const t of [
        'Visits today',
        'Branch watch',
        'Branch money and stock',
        'Waiting for my approval',
    ]) {
        assert.ok(cards.includes(t), t);
    }
});

test('the approvals card sits beside the hero, links only and decides nothing', () => {
    assert.ok(desk.includes('Approvals on your desk'));
    assert.ok(desk.includes('You never decide'));
    assert.doesNotMatch(
        desk,
        /<button|router\.(post|put|patch|delete)|useForm/,
    );
    assert.match(
        day,
        /<SupervisorDesk\s+v-if="\s*supervisorHome\s+&&\s+supervisorHome\.approvals\s+!==\s+false\s+&&\s+desk\s*"/,
    );
});

test('My day swaps the generic branch cards for the supervisor cards and decides nothing there', () => {
    assert.match(day, /<SupervisorCards\s+v-if="supervisorHome"/);
    assert.match(day, /<template v-if="!supervisorHome">/);
    assert.doesNotMatch(
        cards,
        /<button|router\.(post|put|patch|delete)|useForm/,
    );
});
