import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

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
