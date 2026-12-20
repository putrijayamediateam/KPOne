import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = () => read('resources/js/pages/Inventory/MedicineSales.vue');

// CSV downloads, second batch (owner, 15 Dec 2026): the page now offers its CSV, through the shared button only.
test('STK-44: the page shows no patient or doctor field, and its one download is the shared CSV button', () => {
    const ui = page();

    for (const word of ['patient', 'doctor']) {
        assert.ok(!ui.toLowerCase().includes(word), word);
    }

    assert.match(ui, /<CsvDownloadButton\s+kind="medicine-sales"/);
    assert.doesNotMatch(ui, /\.csv/);
});

test('STK-44: the route is permission-gated, no-store and throttled', () => {
    const routes = read('routes/web.php');
    assert.match(
        routes,
        /Route::get\('inventory\/medicine-sales', MedicineSalesController::class\)->middleware\(\['permission:inventory\.medicine_sales\.view\.organisation', 'sensitive\.no-store', 'throttle:60,1'\]\)/,
    );
});
