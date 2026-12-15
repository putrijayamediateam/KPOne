import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    'resources/js/pages/Inventory/MedicineSales.vue',
    'utf8',
);
const service = readFileSync(
    'app/Domain/Organisation/Inventory/Services/MedicineSalesReportService.php',
    'utf8',
);

test('PNL-MED-5: each medicine carries its Self-pay and Panel sales and its cost a unit', () => {
    for (const field of [
        'selfPaySen: number;',
        'panelSen: number;',
        'unitCostSen: number | null;',
    ]) {
        assert.ok(page.includes(field), field);
    }

    assert.match(
        service,
        /'unitCostSen' => \$complete && count\(\$units\) === 1/,
    );
});

test('PNL-MED-5: the page lists the medicines whose cost is above a Panel limit', () => {
    assert.ok(page.includes("Cost above a Panel's limit"));
    assert.ok(page.includes('report.aboveLimit'));
    assert.match(service, /PanelMedicineLimits::class\)->onDate/);
});
