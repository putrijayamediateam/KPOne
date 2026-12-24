import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Owner, 21 Dec 2026 (prototype): Holds & recalls is one page with two tables.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const holds = read('resources/js/pages/Inventory/BatchHolds.vue');
const card = read('resources/js/components/inventory/RecallsCard.vue');
const controller = read(
    'app/Http/Controllers/InventoryBatchHoldController.php',
);

test('Safety holds and recalls: held batches, Place safety hold, Start a recall and Release', () => {
    assert.match(holds, /Safety holds and recalls/);

    // Owner, 22 Dec 2026 (page 3, prototype): no Since column; the date sits on the status chip's tooltip.
    for (const head of ['Product', 'Batch', 'Why', 'Status']) {
        assert.match(holds, new RegExp(`>${head}</th>`));
    }

    assert.doesNotMatch(holds, />Since<\/th>/);
    assert.match(holds, /`Since \$\{since\(row\)\}`/);

    assert.match(holds, /@click="pickOpen = true"/);
    assert.match(holds, /@click="recallCard\?\.openStart\(\)"/);
    assert.match(holds, /@click="show\(row, 'release'\)"/);
    assert.match(holds, /@click="show\(row, 'place'\)"/);
    assert.match(holds, /<Recalls[\s\S]{0,80}embedded/);
});

test('Batch holds and recalls: the prototype columns, Hold a batch and Affected bills', () => {
    assert.match(card, /Batch holds and recalls/);

    for (const head of [
        'Batch',
        'Reason',
        'Since',
        'Current location',
        'Already dispensed',
        'Status',
    ]) {
        assert.match(card, new RegExp(`>\\s*${head}\\s*</th>`));
    }

    assert.match(card, /Hold a batch/);
    assert.match(card, /Affected bills/);
    assert.match(card, /\/inventory\/activity\?/);
    // Recalls started or lifted from this page come back here.
    assert.match(card, /from: props\.embedded \? 'holds' : null/);
    assert.match(card, /defineExpose\(\{ openStart \}\)/);
});

test('the page gets the held batches and the recalls from the existing services', () => {
    assert.match(
        controller,
        /'held' => \$service->page\(\$user, \['show' => 'held'\]\)/,
    );
    assert.match(controller, /\$recalls->page\(\$user, \$branch/);
});
