// Owner, 21 Dec 2026 (card A, "Ikut prototype sebijik"): every inventory report is the prototype's white card with a
// title, period and branch line, Download CSV, the shared period filter and one plain table, then its extra tables.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const card = read('resources/js/components/inventory/InventoryReportCard.vue');
const hubs = read('resources/js/lib/inventory-hubs.ts');
const page = (name) => read(`resources/js/pages/Inventory/${name}.vue`);

test('the report pills follow the prototype, in its order', () => {
    const reports = hubs.slice(hubs.indexOf("key: 'dashboard'"));
    const labels = [
        'Dashboard',
        'Product performance',
        'Service performance',
        'Expiry risk',
        'Slow moving',
        'Stock take differences',
        'Other branches',
        'Receiving log',
        'Self-pay and Panel split',
        'Stock value at cost',
        'Monthly journal summary',
    ];
    let at = 0;

    for (const label of labels) {
        const next = reports.indexOf(`label: '${label}'`, at);
        assert.ok(next > at, label);
        at = next;
    }
});

test('the report card has the four periods, From and To, and the branch note', () => {
    for (const label of [
        'This month',
        'Last month',
        'Last 30 days',
        'Choose dates',
    ]) {
        assert.match(card, new RegExp(`label: '${label}'`));
    }

    assert.match(card, /role="group"\s+aria-label="Period"/);
    assert.match(card, /type="date"/);
    assert.match(card, /Branch follows the branch picker at the top\./);
    assert.match(card, /Focused on the reports the clinic uses most\./);
});

test('a CSV built in the browser quotes every cell and defuses formulas', () => {
    assert.match(card, /\/\^\[=\+\\-@\\t\\r\]\//);
    assert.match(card, /replace\(\/"\/g, '""'\)/);
    assert.match(card, /'\\ufeff'/);
});

test('server CSVs show only behind canDownload, with the chosen dates', () => {
    for (const [name, kind] of [
        ['MedicineSales', 'medicine-sales'],
        ['StockValue', 'stock-value'],
    ]) {
        const source = page(name);
        assert.match(source, /<template v-if="canDownload" #download>/, name);
        assert.match(source, new RegExp(`kind="${kind}"`), name);
        assert.match(source, /from: report\.filters\.from,/, name);
        assert.match(source, /to: report\.filters\.to,/, name);
    }
});

test('live-stock reports have no period filter; the others pass theirs', () => {
    for (const name of ['ExpiryRisk', 'StockHealth', 'BranchReplenishment']) {
        assert.doesNotMatch(page(name), /:period=/, name);
    }

    for (const name of [
        'MedicineSales',
        'ServicePerformance',
        'StockManagement',
        'ReceivingLog',
        'PayerMix',
        'StockValue',
        'JournalSummary',
        'Dashboard',
    ]) {
        assert.match(page(name), /:period="/, name);
    }
});

test('report pages only read: no form and no POST', () => {
    for (const name of [
        'MedicineSales',
        'ServicePerformance',
        'ExpiryRisk',
        'StockHealth',
        'StockManagement',
        'BranchReplenishment',
        'ReceivingLog',
        'PayerMix',
        'StockValue',
        'JournalSummary',
    ]) {
        const source = page(name);
        assert.doesNotMatch(source, /<form|router\.post|useForm/, name);
    }
});

test('the prototype tables carry its column names', () => {
    const columns = {
        MedicineSales: [
            'Product',
            'Units',
            'Bills',
            'Sales',
            'Cost',
            'Margin',
            'Check',
            'Lines',
            'Shortfall',
        ],
        ServicePerformance: ['Service', 'Times', 'Sales'],
        ExpiryRisk: ['SKU', 'Expiry', 'On hand', 'Used before expiry?'],
        StockHealth: ['Product', 'On hand', 'Daily usage', 'Days of stock'],
        StockManagement: [
            'Stock take',
            'Branch',
            'Date',
            'Items',
            'With difference',
            'Net change',
            'Accuracy',
            'Count differences',
            'Write-offs',
        ],
        BranchReplenishment: [
            'Product',
            'Can spare',
            'Branch in need',
            'Branch with extra',
        ],
        ReceivingLog: ['Date', 'Supplier', 'PO', 'Lines', 'Note'],
        PayerMix: [
            'Product',
            'Self-pay sales',
            'Panel sales',
            'Panel share',
            'Month',
            'Self pay',
            'Panel',
            'Type',
        ],
        StockValue: [
            'Product',
            'On hand',
            'Cost each',
            'Value',
            'Group',
            'Stock value',
            'Margin 30%+',
            'Margin under 10%',
        ],
    };

    for (const [name, heads] of Object.entries(columns)) {
        const source = page(name);

        for (const h of heads) {
            assert.ok(
                source.includes(`h: '${h.replace("'", "\\'")}'`),
                `${name}: ${h}`,
            );
        }
    }
});

test('the accountant banner stays under the money reports', () => {
    for (const name of ['MedicineSales', 'PayerMix', 'StockValue']) {
        assert.match(page(name), /\{\{ report\.banner \}\}/, name);
    }
});

test('the dashboard keeps the prototype tiles and shows cost only when the server sends it', () => {
    const dash = page('Dashboard');

    for (const label of [
        'Units dispensed',
        'Bills with medicine',
        'Medicine sales',
        'Margin',
        'Stock value at cost',
        'SKUs expiring within 3 months',
    ]) {
        assert.match(dash, new RegExp(`label: '${label}'`), label);
    }

    assert.match(dash, /\.\.\.\(d\.value\.cost\s*\?/);
    assert.match(dash, /\.\.\.\(d\.value\.canSales\s*\?/);
    assert.match(dash, /title="Dashboard"/);
    assert.match(dash, /\bbare\b/);
});
