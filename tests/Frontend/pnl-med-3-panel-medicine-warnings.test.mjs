import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

// PNL-MED-3 (owner, 15 Dec 2026): Panel medicine warnings on the doctor's plan, Dispensary and the draft bill. They
// never block anything; the doctor never sees an item price (PNL-26b).
test('one warning component shows a row and a summary place', () => {
    const component = read('resources/js/components/PanelMedicineWarnings.vue');
    assert.match(component, /place: 'row' \| 'summary'/);
    assert.match(component, /A warning only\. Nothing is blocked\./);
    assert.ok(
        !/disabled|@click/.test(component),
        'the warning has no action and blocks nothing',
    );
});

test('the live check posts the lines on screen and shows nothing on an error', () => {
    const composable = read(
        'resources/js/composables/usePanelMedicineWarnings.ts',
    );
    assert.match(composable, /setTimeout\(run, 400\)/);
    assert.match(
        composable,
        /JSON\.stringify\(\{ \.\.\.extra\(\), lines: body \}\)/,
    );
    assert.match(composable, /catch \{/);
});

test('the doctor, the Dispensary and the draft bill each show the warnings', () => {
    const plan = read(
        'resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue',
    );
    assert.match(plan, /\/encounter\/treatment-plan\/panel-medicine-warnings/);
    assert.match(plan, /<PanelMedicineWarnings[\s\S]*?place="row"/);
    assert.match(plan, /<PanelMedicineWarnings[\s\S]*?place="summary"/);

    const dispensary = read('resources/js/pages/Dispensary/Show.vue');
    assert.match(dispensary, /\/panel-medicine-warnings/);
    assert.match(dispensary, /forms\[item\.publicId\]\?\.quantity/);

    const billing = read(
        'resources/js/components/billing/BillingWorkspace.vue',
    );
    assert.match(billing, /billing\.panelMedicineWarnings \?\? \[\]/);
    const confirm = billing.indexOf('data-testid="billing-hero-finalize"');
    assert.ok(
        billing.lastIndexOf('<PanelMedicineWarnings', confirm) >
            billing.lastIndexOf('</section>', confirm),
        'the warnings sit just before Confirm bill',
    );
});
