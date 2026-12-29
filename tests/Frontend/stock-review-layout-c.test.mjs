import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/StockReview.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

// Owner, 28 Dec 2026: the Stock list look.
test('tiles and four pills choose the list, and the choice stays in the URL and after saving', () => {
    assert.match(page, /<InventoryTiles :tiles="tiles"/);
    assert.match(flat, /<InventoryPills v-model="view" :pills="viewTabs"/);
    assert.match(
        flat,
        /v === 'at_risk' \? props\.atRisk\.total : props\.review\.lists\[v\]\.total/,
    );
    assert.match(flat, /v-for="k in kinds" v-show="view === k"/);
    assert.match(flat, /v-show="view === 'at_risk'"/);
    assert.match(flat, /view: view\.value,/);
    assert.equal((page.match(/preserveState: true/g) ?? []).length, 2);
});

test('rows have formatted dates, an overdue chip and one button; the pop-up holds the history and the difference', () => {
    assert.match(flat, /formatDate\(row\.expiry\)/);
    assert.match(flat, /formatDate\(\s*row\.latest\.reviewBy\s*\)/);
    assert.match(
        flat,
        /v-if="row\.latest\.overdue" class="ml-1\.5" :class="chip\.red"/,
    );
    assert.match(flat, /openRow\(\$event, \(\) => show\(k, row\)\)/);
    assert.match(flat, /v-for="entry in selected\.history"/);
    assert.match(flat, /v-if="canReportRow\(kind, selected\)"/);
    assert.match(flat, /v-if="review\.lists\[k\]\.lastPage > 1"/);
    assert.doesNotMatch(page, /BackLink|matching items|DifferenceRowMenu/);
});

test('no About box; the pop-up says an acknowledgement changes nothing', () => {
    assert.doesNotMatch(page, /aboutOpen|About this page|linear-gradient/);
    assert.match(flat, /It changes no stock and sends nothing\./);
});
