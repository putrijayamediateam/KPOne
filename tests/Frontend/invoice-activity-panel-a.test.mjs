import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Panel 5, layout A (owner, 10 Dec 2026): a blue summary band, entries grouped under their day on one soft card,
// amounts on the right, and a sticky bottom bar with Refresh, Note history and Add note as 44 px pills.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const drawer = read(
    'resources/js/components/billing/InvoiceActivityDrawer.vue',
);
const notes = read('resources/js/components/billing/InvoiceNotes.vue');

test('summary band and day groups, no outlined entry boxes', () => {
    assert.match(drawer, /data-testid="invoice-activity-summary"/);
    assert.match(drawer, /from-\[#1f6fe0\] to-\[#0a56c2\]/);
    assert.match(drawer, /v-for="group in days"/);
    assert.match(drawer, /const splitTime = /);
    assert.doesNotMatch(drawer, /rounded-lg border bg-card p-3/);
    assert.match(drawer, /shrink-0 font-semibold tabular-nums/);
});

test('a sticky bottom bar holds Refresh and the notes buttons as pills; Load more stays with the list', () => {
    const foot = drawer.slice(
        drawer.indexOf('data-testid="invoice-activity-foot"') - 200,
    );
    assert.match(foot, /sticky bottom-0 z-10 mt-auto/);
    assert.match(foot, /h-11 flex-1 rounded-full[\s\S]*?Refresh/);
    assert.match(foot, /<InvoiceNotes\s+v-if="notesContext"[\s\S]*?drawer/);
    assert.match(
        drawer,
        /w-full rounded-full"[\s\S]*?@click="load\(true\)"[\s\S]*?Load more/,
    );
    assert.match(notes, /drawer\s*\?\s*'order-2 h-11 flex-\[2\] rounded-full'/);
    // Outside the drawer the notes buttons keep their small outline look.
    assert.match(notes, /'h-\[30px\] px-2 text-xs'/);
});
