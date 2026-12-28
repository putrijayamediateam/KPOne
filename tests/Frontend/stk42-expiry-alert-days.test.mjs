import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('STK-42: the SKU edit screen offers alert days only when the SKU tracks expiry', () => {
    const ui = read('resources/js/components/inventory/SkuEditDialog.vue');
    assert.ok(ui.includes('Alert before expiry (days)'));
    assert.ok(ui.includes('Leave empty for 90'));
    assert.match(ui, /v-if="tracksExpiry\(sku\)"/);
    assert.match(ui, /errorFor\('expiry_alert_days'\)/);
    assert.match(ui, /delete sent\.expiry_alert_days/);
    assert.match(
        ui,
        /String\(data\.expiry_alert_days \?\? ''\)\.trim\(\) === ''/,
    );
});

test('STK-42: Stock review rewords the expiring sentence and adds a read-only at-risk section', () => {
    const ui = read('resources/js/pages/Inventory/StockReview.vue');
    assert.match(ui, /within each\s+item's\s+alert days/);
    assert.ok(ui.includes('At risk in 6 months'));
    assert.ok(ui.includes('Sorted by value, highest first.'));
    assert.ok(ui.includes('Sorted by expiry date, soonest first.'));
    assert.match(ui, /an average\s+cost, not what was paid for this batch/);

    for (const label of [
        '(estimate)',
        '(part)',
        'No cost recorded',
        'Value (RM)',
    ]) {
        assert.ok(ui.includes(label), label);
    }

    assert.match(ui, /v-if="atRisk\.banner"/);
    assert.match(ui, /v-if="atRisk\.sortedBy === 'value'"/);
    assert.match(ui, /search\('at_risk', next\)/);
    assert.match(ui, /parameters\.at_risk_page/);
    // The section has no acknowledge button.
    const section = ui.slice(
        ui.indexOf('data-testid="at-risk"'),
        ui.indexOf('<ReportDifferenceSheet\n'),
    );
    assert.doesNotMatch(section, /Acknowledge|show\(/);
    assert.doesNotMatch(ui, /v-html|localStorage|sessionStorage/);
});

test('STK-42: value comes only from the controller, never from page()', () => {
    const controller = read(
        'app/Http/Controllers/InventoryStockReviewController.php',
    );
    assert.match(controller, /'atRisk' => \$service->atRisk\(/);
    const service = read(
        'app/Domain/Organisation/Inventory/Services/InventoryStockReviewService.php',
    );
    const page = service.slice(
        service.indexOf('public function page('),
        service.indexOf('public function atRisk('),
    );
    assert.doesNotMatch(page, /WeightedAverageCostService|atRisk|valueSen/);
    assert.match(service, /COALESCE\(s\.expiry_alert_days, \?\)/);
    assert.match(service, /SupplierTermsService::COST_PERMISSION/);
    const tool = read('app/Domain/Agents/Tools/InventoryStockReviewTool.php');
    assert.match(tool, /LEAST\(COALESCE\(s\.expiry_alert_days, \?\), \?\)/);
});

test("STK-42: Daniel's review — legend, whole quantities, batch count, urgency and a number box", () => {
    const ui = read('resources/js/pages/Inventory/StockReview.vue');
    assert.match(ui, /data-testid="at-risk-legend"/);
    assert.ok(
        ui.includes("estimate: cost taken from the purchase order's estimate"),
    );
    assert.match(ui, /:aria-label="`Value: \$\{valueLabel\(row\)\}`"/);
    assert.match(ui, /quantityWithUnit\(\s*row\.quantity,\s*row\.stock_unit/);
    assert.match(ui, /v-if="row\.skuBatches > 1"/);
    assert.match(
        ui,
        /row\.daysLeft <= 0 \? 'Expired' : row\.daysLeft < 30 \? 'Soon' : null/,
    );
    assert.match(ui, /data-testid="at-risk-urgency"/);
    const skus = read('resources/js/components/inventory/SkuEditDialog.vue');
    assert.match(skus, /type="number"\s+min="7"\s+max="365"/);
});
