import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('Reorder suggestions explains its method and writes nothing', () => {
    const page = read('resources/js/pages/Inventory/ReorderSuggestions.vue');
    // Port (demo ReorderSuggestions): the note moved into the side column, so line breaks differ; compare flattened text.
    const flat = page.replace(/\s+/g, ' ');
    assert.match(
        flat,
        /Suggested = reorder level − on hand − on order − incoming \+ \{\{ suggestions\.lookBackDays \}\}-day average use × lead time, rounded up to whole packs and at least the supplier's minimum order\./,
    );
    assert.match(page, /Nothing is ordered from this page\./);
    assert.match(page, /At reorder level, no order needed/);
    assert.match(page, /v-if="row\.onHand === '0\.000'"[\s\S]*?>Out of stock</);
    assert.match(page, /min-\[480px\]:grid-cols-2 lg:grid-cols-4/);
    // Read only: no form posts anything.
    assert.doesNotMatch(page, /useForm|router\.(post|put|patch|delete)/);
    assert.match(page, /router\.get\(\s*'\/inventory\/reorder-suggestions'/);
});

test('Reorder suggestions keeps cost and tap targets in line with the design rules', () => {
    const page = read('resources/js/pages/Inventory/ReorderSuggestions.vue');
    assert.match(
        page,
        /suggestions\.canSeeCost &&\s+row\.supplier &&\s+row\.suggestedPacks !== null/,
    );
    assert.match(
        page.replace(/\s+/g, ' '),
        /Estimated costs are shown only to a Director or Finance Officer\./,
    );
    // Port (demo ReorderSuggestions): the Show select became two pills; each is 44 px below 1024 px.
    // Owner, 7 Dec 2026: every pill choice slides (SlidingPill).
    assert.match(
        page,
        /min-h-11 cursor-pointer items-center justify-center gap-1\.5 rounded-full px-3\.5/,
    );
    assert.match(page, /'Need ordering'/);
    assert.match(page, /href="\/inventory\/supplier-terms"/);
});
