// STK-73 (owner, 16 Dec 2026, "Hold for review"): PO receiving gets an "Item not on this list" button. The receiver
// records the item on hold; a Finance Officer or Director adds it to the order or returns it to the supplier.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Inventory/Receiving.vue');
const card = read('resources/js/components/inventory/UnorderedItems.vue');

test('PO receiving shows the items-not-on-the-order card', () => {
    assert.match(
        page,
        /import UnorderedItems from '@\/components\/inventory\/UnorderedItems\.vue'/,
    );
    assert.match(page, /<UnorderedItems :data="unorderedItems" \/>/);
});

test('every action is an outline pill button, never a text link', () => {
    for (const label of [
        'Item not on this list',
        'Add to the order',
        'Return to the supplier',
    ]) {
        assert.ok(card.includes(`>${label}</Button`), label);
    }

    assert.match(card, /rounded-full border border-input/);
    assert.doesNotMatch(card, /<a\s|<Link\s/);
});

test('the item is picked with the search-as-you-type picker and posts to the STK-73 routes', () => {
    assert.match(
        card,
        /<InventorySearchSelect[\s\S]*?kind="skus"[\s\S]*?context="operations"/,
    );
    assert.match(card, /\/unordered-items`/);
    assert.match(card, /\/inventory\/unordered-items\/\$\{[^}]+\}\/decision`/);
    assert.match(card, /idempotency_key = crypto\.randomUUID\(\)/);
    assert.match(card, /lock_version = item\.lockVersion/);
});

test('only an allowed decider sees the decision buttons, and the reasons are a fixed list', () => {
    assert.match(card, /v-if="item\.canDecide"/);

    for (const reason of [
        'needed',
        'agreed_with_supplier',
        'not_needed',
        'wrong_item',
        'damaged',
        'short_expiry',
    ]) {
        assert.ok(card.includes(reason), reason);
    }

    assert.match(card, /Credit note number \(optional\)/);
});
