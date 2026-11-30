import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const cards = readFileSync(
    'resources/js/components/spaces/WorkCards.vue',
    'utf8',
);
const day = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');

test('the work cards carry the demo blocks and decide nothing', () => {
    for (const t of [
        'Invoices to claim',
        'Overdue claims',
        'Price change waiting',
        'Panel figures',
        'Central store now',
        'POs waiting for the Director',
    ]) {
        assert.ok(cards.includes(t), t);
    }

    assert.doesNotMatch(
        cards,
        /<button|router\.(post|put|patch|delete)|useForm/,
    );
});

test('My day mounts the work cards for those roles and hides the generic duplicates', () => {
    assert.match(day, /<WorkCards\s+v-if="workHome"/);
    assert.ok(
        (day.match(/<template\s+v-if="[^"]*!workHome[^"]*"\s*>/g) ?? [])
            .length >= 4,
    );
    assert.match(day, /'workHome'/);
});
