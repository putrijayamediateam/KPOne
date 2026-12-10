import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

// Page review 55 (owner pick 9 Dec 2026, layout B): blue top card, list beside the chosen batch and its actions.
const page = readFileSync(
    'resources/js/pages/Inventory/BatchHolds.vue',
    'utf8',
);

test('a blue card holds the count tiles, the search and the rules behind About', () => {
    const hero = page.slice(
        page.indexOf('data-testid="holds-hero"'),
        page.indexOf('aria-label="Batches"'),
    );
    assert.match(hero, /role="radiogroup"/);
    assert.match(hero, /role="radio"/);
    assert.match(hero, /holds\.counts\.held/);
    assert.match(hero, /role="search"/);
    assert.match(hero, /:aria-expanded="aboutOpen"/);
    assert.match(hero, /v-show="aboutOpen"[\s\S]*data-testid="hub-page-note"/);
    assert.match(hero, /never\s+the\s+person\s+who\s+placed\s+the\s+hold/);
    assert.match(
        hero,
        /changes\s+no\s+quantity\s+and\s+creates\s+no\s+movement/,
    );
});

test('a row is chosen from anywhere in it, and only held batches carry a chip', () => {
    assert.match(
        page,
        /import \{ openRow \} from '@\/composables\/useRowLink'/,
    );
    assert.match(page, /openRow\(\$event, \(\) => choose\(row\.public_id\)\)/);
    assert.doesNotMatch(
        page,
        /No active branch hold<\/p>\s*<div\s+class="flex shrink-0/,
    );
    const list = page.slice(
        page.indexOf('aria-label="Batch holds"'),
        page.indexOf('data-testid="selected-batch"'),
    );
    assert.doesNotMatch(list, /No active branch hold/);
    assert.doesNotMatch(list, /Place safety hold|Release hold/);
});

test('Place and Release sit on the chosen batch as the main buttons', () => {
    const side = page.slice(page.indexOf('data-testid="selected-batch"'));
    assert.match(
        side,
        /v-if="focused\.canPlace"[\s\S]{0,400}@click="show\(focused, 'place'\)"/,
    );
    assert.match(
        side,
        /v-if="focused\.canRelease"[\s\S]{0,400}@click="show\(focused, 'release'\)"/,
    );
    assert.match(side, /A different authorised checker is required for/);
    assert.match(side, /aria-label="Hold history"/);
    assert.match(page, /v-if="holds\.lastPage > 1"/);
    assert.doesNotMatch(page, /<aside/);
});
