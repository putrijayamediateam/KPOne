import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

// PKG-4c (owner pick C, 16 Dec 2026): a count card, a Package pill on the row and a note in the side panel.
test('Medicine sales marks medicines sold in a package', () => {
    const page = read('resources/js/pages/Inventory/MedicineSales.vue');

    assert.match(page, /label: 'Sold in packages'/);
    assert.match(page, /data-testid="sales-package-pill"/);
    assert.match(page, /data-testid="sales-package-note"/);
    assert.match(page, /counted at their share of the package price/);
    assert.doesNotMatch(page, /data-preview-only/);
});

test('the reports read the package share instead of the RM 0.00 line total', () => {
    for (const file of [
        'app/Domain/Shared/Services/ClinicInsightsService.php',
        'app/Domain/Shared/Services/ClinicInsightsReportService.php',
        'app/Domain/Organisation/Inventory/Services/StockValuationReportService.php',
        'app/Domain/Organisation/Inventory/Services/MedicineSalesReportService.php',
    ]) {
        const source = read(file);
        assert.match(
            source,
            /coalesce\((l|lines)\.package_share_sen, (l|lines)\.line_total_sen\)/,
            file,
        );
        assert.doesNotMatch(
            source,
            /(SUM|sum)\((l|lines)\.line_total_sen\)/,
            file,
        );
    }
});
