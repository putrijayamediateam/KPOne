import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const cards = readFileSync(
    'resources/js/components/spaces/MoneyCards.vue',
    'utf8',
);
const day = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');

test('the money cards carry the demo blocks and decide nothing', () => {
    for (const t of [
        'Branch money and targets',
        'Branch money and stock',
        'Panel outstanding',
        'Days to approve',
        'Supplier bills waiting',
    ]) {
        assert.ok(cards.includes(t), t);
    }

    assert.doesNotMatch(
        cards,
        /<button|router\.(post|put|patch|delete)|useForm/,
    );
});

test('My day mounts the money cards for the money roles and hides the generic duplicates', () => {
    assert.match(day, /<MoneyCards\s+v-if="moneyHome"/);
    assert.ok(
        (day.match(/<template\s+v-if="[^"]*!moneyHome[^"]*"\s*>/g) ?? [])
            .length >= 10,
    );
    assert.match(day, /'moneyHome'/);
});
