import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (name) =>
    readFileSync(
        new URL(
            `../../resources/js/pages/Inventory/${name}.vue`,
            import.meta.url,
        ),
        'utf8',
    );

// Owner, 8 Dec 2026: a tab on a hub's row opens a page with the same hub header and tab row, so the pill slides and
// the menu's Purchasing link lands on a page that looks like the rest of Purchasing.
const hubPages = {
    stock: [
        'Index',
        'StockReview',
        'TreatmentUsage',
        // STK-66 (owner pick A, 15 Dec 2026): Batch holds is a second-row tab of Expiry and batches.
        'BatchHolds',
    ],
    // Menu 2 (15 Dec 2026): Update stock and Transfer stock, with Other branches and the Central store under it.
    movement: [
        'UpdateStock',
        'Transfers',
        'BranchReplenishment',
        'CentralStore',
    ],
    purchasing: [
        'PurchaseRequests',
        'ReorderSuggestions',
        'Rfqs',
        'SupplierInvoices',
        'SupplierReturns',
        'SupplierTerms',
        'HandCosts',
    ],
    // Menu 5 (owner, 15 Dec 2026): Stock take, Stock management, Losses and Safety.
    // Menu 6 (owner, 15 Dec 2026): Stock value, Medicine sales and Not moving moved to the Sales & cost hub.
    sales: ['StockValue', 'MedicineSales', 'StockHealth', 'PayerMix'],
    // Menu 8 (owner, 15 Dec 2026): Readiness and Opening stock are Setup tabs.
    setup: ['Readiness', 'OpeningImport'],
    control: [
        'GovernedStock',
        'StockManagement',
        'Recalls',
        'ControlledRegister',
    ],
};

test('every Stock, Stock movement, Purchasing and Stock control tab page has its hub header and tab row', () => {
    for (const [hub, names] of Object.entries(hubPages)) {
        for (const name of names) {
            const page = read(name);
            // STK-66b (owner, 15 Dec 2026): the side menu carries the hubs; the header's hub link row is gone.
            assert.doesNotMatch(page, /<InventoryHubLinks/, name);
            assert.match(
                page,
                new RegExp(`<InventoryHubTabs[\\s\\S]{0,80}hub="${hub}"`),
                name,
            );
            assert.doesNotMatch(
                page,
                /BackLink href="\/inventory" label="Inventory"/,
                name,
            );
        }
    }
});
