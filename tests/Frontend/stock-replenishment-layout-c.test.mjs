import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/BranchReplenishment.vue',
        import.meta.url,
    ),
    'utf8',
);

// Page 49 (owner pick C, 8 Dec 2026).
// Menu 2 (15 Dec 2026): Other branches is a second-row tab of Transfer stock.
test('Other branches is a tab of Transfer stock in the Stock movement hub', () => {
    assert.match(page, /<PageHeader\s+title="Stock movement"/);
    assert.match(
        page,
        /<InventoryHubTabs\s+hub="movement"\s+current="transfer"\s+sub="replenishment"\s*\/>/,
    );
    assert.doesNotMatch(page, /BackLink|ActionLink/);
});

test('one Request these button, in the blue card', () => {
    assert.equal((page.match(/@click="requestThese"/g) ?? []).length, 1);
    assert.match(
        page,
        /data-testid="replenishment-hero"[\s\S]*?data-testid="replenishment-request-these"/,
    );
    assert.doesNotMatch(page, /replenishment-request-these-mobile/);
});

test('method behind a toggle, one-line rows, − / + in the row, pager only past one page', () => {
    assert.match(page, /:aria-expanded="methodOpen"/);
    // Page 49 (owner pick B, 9 Dec 2026, assertion change approved): one line a medicine instead of the column grid;
    // the whole row opens its details.
    assert.match(
        page,
        /data-testid="replenishment-row"\s+@click="toggleOpen\(row\.key\)"/,
    );
    assert.match(page, /data-testid="replenishment-line"/);
    assert.match(page, /ticked\.includes\(row\.key\) &&\s+stepLimits\(row\)/);
    assert.match(page, /v-if="suggestions\.lastPage > 1"/);
    assert.match(page, /sent from this branch in Transfers/);
    assert.doesNotMatch(page, /in Inventory\s+operations/);
});
