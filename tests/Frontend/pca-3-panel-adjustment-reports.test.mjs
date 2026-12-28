import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const flat = (src) => src.replace(/\s+/g, ' ');

test('PCA-3: Insights shows Panel claim adjustments as their own signed row, dated by confirmation', () => {
    const reconciliation = flat(
        read('resources/js/components/insights/SalesReconciliation.vue'),
    );
    assert.ok(reconciliation.includes('Panel claim adjustments'));
    assert.match(
        reconciliation,
        /totals\.panelAdjustmentsSen < 0 \? '−' : '\+'/,
    );
    assert.ok(
        flat(read('resources/js/pages/Insights/Report.vue')).includes(
            'Refund credits and Panel claim adjustments count on the day they were approved or confirmed, so past days never change.',
        ),
    );
    assert.match(
        read('resources/js/types/insights.ts'),
        /panelAdjustmentsSen: number;/,
    );
});

test('PCA-3: Invoice Detail Report and Panel invoices say the Panel adjustment is already inside the Panel figure', () => {
    // Changed 2026-12-28 (Reports idea 9): the adjustment reads "includes +RM 2.00 adjusted" under the Panel figure.
    const detail = flat(
        read('resources/js/components/reports/InvoiceDetailTable.vue'),
    );
    assert.match(
        detail,
        /includes \{\{ adjusted\(row\.panelAdjustmentSen\) \}\} adjusted/,
    );
    assert.ok(
        detail.includes('sen > 0 ? `+${myrNoBreak(sen)}` : myrNoBreak(sen)'),
    );
    const invoices = flat(read('resources/js/pages/PanelInvoices/Index.vue'));
    assert.ok(invoices.includes('Panel adjustment (included in Panel amount)'));
    assert.ok(invoices.includes("row.panelAdjustmentSen > 0 ? '+' : '−'"));
});

test('PCA-3: the Daily summary signs the adjustment figure and explains its date in How this is counted', () => {
    // Changed 2026-12-28 (Reports ideas 7, 8 and 12): the figure sits in the day's details, its date in the closed row.
    const figures = flat(
        read('resources/js/components/reports/DailySummaryFigures.vue'),
    );
    assert.ok(
        figures.includes(
            'name === ADJUSTMENTS && value > 0 ? `+${myr(value)}` : myr(value)',
        ),
    );
    assert.ok(
        read(
            'app/Domain/Shared/Services/DailySummaryReportService.php',
        ).includes('Each counts on the day it was confirmed'),
    );
});
