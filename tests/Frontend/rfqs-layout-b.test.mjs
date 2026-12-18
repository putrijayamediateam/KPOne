import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/Inventory/Rfqs.vue', import.meta.url),
    'utf8',
);

// Page 62 (owner pick B, 9 Dec 2026).
// STK-66b (owner, 15 Dec 2026): the hub link row is gone, so the button is the header's own action.
test('Start a quote round sits in the Purchasing header actions', () => {
    assert.match(
        page,
        /<PageHeader title="Inventory"[^>]*>\s*<template #actions>\s*<Button[\s\S]{0,200}data-testid="rfq-start"/,
    );
    assert.doesNotMatch(page, /<InventoryHubLinks/);
    assert.match(
        page,
        /<InventoryHubTabs hub="purchasing" current="reorder" sub="rfqs" \/>/,
    );
});

test('the blue card holds three status tiles that choose the list', () => {
    assert.match(page, /data-testid="rfq-hero"[\s\S]*?data-testid="rfq-tile"/);
    assert.match(page, /:aria-pressed="rfqs\.tab === tile\.value"/);
    assert.match(page, /@click="visit\(\{ tab: tile\.value \}\)"/);
    assert.doesNotMatch(page, /<OperationalTabs/);
    assert.match(
        page,
        /v-show="aboutOpen"[\s\S]{0,240}data-testid="hub-page-note"/,
    );
});

test('rounds are one soft list, one line per round at 1366', () => {
    assert.match(page, /lg:grid-cols-\[minmax\(200px,1\.7fr\)/);
    assert.match(page, /<span>Items<\/span><span>Deliver to<\/span>/);
    assert.doesNotMatch(page, /rounded-\[14px\] border bg-card p-4/);
    assert.match(page, /open: 'No open quote rounds\.'/);
    assert.match(page, /v-if="rfqs\.rounds\.lastPage > 1"/);
});

test('owner, 9 Dec 2026: a quote round opens from anywhere in its row; the items stay a link', () => {
    const page = readFileSync(
        new URL('../../resources/js/pages/Inventory/Rfqs.vue', import.meta.url),
        'utf8',
    );
    assert.match(
        page,
        /import \{ openRow \} from '@\/composables\/useRowLink';/,
    );
    const row = page.slice(page.indexOf('v-for="round in rfqs.rounds.rows"'));
    assert.match(
        row.slice(0, 600),
        /cursor-pointer[\s\S]*@click="\s*openRow\(\s*\$event,\s*`\/inventory\/rfqs\/rounds\/\$\{round\.publicId\}`,?\s*\)\s*"/,
    );
    assert.match(
        row,
        /<ActionLink\s+:href="`\/inventory\/rfqs\/rounds\/\$\{round\.publicId\}`"/,
    );
});
