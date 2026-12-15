import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// PKG-4a (owner, 14 Dec 2026): Add package fills the treatment plan draft, and the doctor saves it as usual.
const strip = readFileSync(
    'resources/js/pages/Clinical/Partials/PackageSuggestionsStrip.vue',
    'utf8',
);
const panel = readFileSync(
    'resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue',
    'utf8',
);
const packages = readFileSync(
    'resources/js/pages/Catalogue/Packages.vue',
    'utf8',
);

test('Add package goes through the treatment plan draft, never straight to the server', () => {
    assert.match(strip, /\+ Add package/);
    assert.doesNotMatch(strip, /router\.|useForm|fetch\(/);
    assert.match(panel, /const addPackage = \(/);
    assert.match(panel, /addPackage,/);
});

test('the panel refuses a package it cannot add whole', () => {
    assert.match(panel, /Review allergies first: this package has medicines\./);
    assert.match(panel, /is already in the plan\. Withdraw it first/);
    assert.match(panel, /!props\.plan\.canSave/);
});

test('only a new order sends its package, and rows show the package name', () => {
    assert.match(
        panel,
        /package_public_id: row\.public_id \? null : row\.package_public_id/,
    );
    assert.match(panel, /data-testid="order-package-badge"/);
});

test('package medicines take default directions on the Packages page', () => {
    for (const label of [
        'Dose amount',
        'Dose unit',
        'How often',
        'How long',
        'Instruction',
    ]) {
        assert.match(packages, new RegExp(`aria-label="${label}"`));
    }
});
