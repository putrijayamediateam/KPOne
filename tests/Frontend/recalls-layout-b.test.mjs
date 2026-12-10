import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

// Page review 56 (owner pick 9 Dec 2026, layout B): blue top card, the list beside the chosen recall and its actions.
const page = readFileSync('resources/js/pages/Inventory/Recalls.vue', 'utf8');

test('a blue card holds the Active and Lifted tiles, Start a recall and the rules behind About', () => {
    const hero = page.slice(
        page.indexOf('data-testid="recalls-hero"'),
        page.indexOf('v-if="!recalls.recalls.rows.length"'),
    );
    assert.match(hero, /role="radio"/);
    assert.match(hero, /@click="visit\(\{ tab: tile\.value \}\)"/);
    assert.match(hero, /data-testid="recall-start"/);
    assert.match(hero, /:aria-expanded="aboutOpen"/);
    assert.match(hero, /v-show="aboutOpen"[\s\S]*data-testid="hub-page-note"/);
    assert.match(hero, /never\s+the\s+person\s+who\s+started\s+it/);
    assert.doesNotMatch(page, /OperationalTabs/);
});

test('two columns: the list and the chosen recall, with no third column', () => {
    assert.match(page, /lg:grid-cols-\[300px_minmax\(0,1fr\)\]/);
    assert.doesNotMatch(page, /xl:grid-cols-\[300px_minmax\(0,1fr\)_320px\]/);
    assert.match(page, /@click="choose\(recall\.publicId\)"/);
});

test('Lift recall and the stock links sit under the chosen recall', () => {
    const card = page.slice(page.indexOf('data-testid="recall-card"'));
    const steps = card.slice(card.indexOf('data-testid="recall-next-steps"'));
    assert.match(
        steps,
        /recalls\.can\.lift && recall\.status === 'active'[\s\S]*@click="openLift\(recall\)"/,
    );
    assert.match(steps, /v-if="recall\.startedByYou"/);
    assert.match(steps, /href="\/inventory\/batch-holds"/);
    assert.match(steps, /data-testid="recall-read-only"/);
    assert.equal(
        (page.match(/data-testid="recall-next-steps"/g) ?? []).length,
        1,
    );
});
