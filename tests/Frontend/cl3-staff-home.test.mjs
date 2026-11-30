import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const cards = readFileSync(
    'resources/js/components/spaces/StaffCards.vue',
    'utf8',
);
const day = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');

test('the HR cards carry the demo wording and decide nothing', () => {
    for (const t of [
        'HR at a glance',
        'Credentials due',
        'Away today',
        'Staff on shift now',
    ]) {
        assert.ok(cards.includes(t), t);
    }

    assert.doesNotMatch(
        cards,
        /<button|router\.(post|put|patch|delete)|useForm/,
    );
});

test('My day mounts the HR cards for the HR layout and hides the generic HR block', () => {
    assert.match(day, /<StaffCards\s+v-if="staffHome"/);
    assert.ok(
        (day.match(/<template v-if="[^"]*!staffHome[^"]*">/g) ?? []).length >=
            2,
    );
    assert.match(day, /'staffHome'/);
});
