import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// PKG-4b (owner, 14 Dec 2026): one package line on the bill, its items indented at RM 0.00, and a warning before a
// doctor or CA gives less than the package holds.
const read = (path) => readFileSync(path, 'utf8');

test('every bill view indents the items inside a package', () => {
    for (const path of [
        'resources/js/components/billing/BillingChargeRows.vue',
        'resources/js/components/billing/OfficialDocument.vue',
        'resources/js/pages/Billing/Print.vue',
        'resources/js/pages/Billing/Invoice.vue',
        'resources/js/pages/Billing/Review.vue',
    ]) {
        assert.match(read(path), /line\.inPackage/, path);
    }
});

test('the doctor is warned before saving less than the package', () => {
    const panel = read(
        'resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue',
    );
    assert.match(panel, /const packageWarnings = computed/);
    assert.match(panel, /data-testid="package-warning"/);
    assert.match(
        panel,
        /will not apply: .*Its items will be billed at their own prices\./,
    );
});

test('the CA sees what each package needs, and the warning when less is given', () => {
    const dispensary = read('resources/js/pages/Dispensary/Show.vue');
    assert.match(dispensary, /const packageNotes = computed/);
    assert.match(dispensary, /data-testid="package-note"/);
    assert.match(dispensary, /for the package price\./);
});
