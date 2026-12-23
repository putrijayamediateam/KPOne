import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// CAT-7 (owner decision 2026-11-06, "go with CAT-7, hide the price tier tab"): SET-01 Price tier is skipped, so the
// settings menu on Prescribing Options no longer shows a greyed "Price tier" item.

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read(
    'resources/js/pages/InventoryServicesSettings/MedicineDetails.vue',
);
// Page review C (owner, 9 Dec 2026): Prescribing Options and Suppliers are tabs of the one Catalogue hub, so the old
// two-item settings menu is gone; the hub's own tab list is checked for no Price tier instead.
const suppliers = read(
    'resources/js/pages/InventoryServicesSettings/Suppliers.vue',
);
const hubs = read('resources/js/lib/inventory-hubs.ts');
// Option B (owner, 15 Dec 2026): the Catalogue hub's tabs moved into Setup; slice 2 (owner, 18 Dec 2026) moves
// Prescribing options to Product & service and keeps Supplier settings in Setup, so the whole tab list is checked.
const catalogue = hubs;

test('Prescribing Options and Suppliers are Catalogue hub tabs with no Price tier item', () => {
    // Owner, 21 Dec 2026 (card A): Prescribing options is a Clinic settings tab.
    // Settings rebuild (owner OK pending, 23 Dec 2026): the shared Settings header carries the clinic settings tabs.
    assert.match(page, /<SettingsFrame current="options" \/>/);

    for (const [source, key] of [
        [page, 'options'],
        [suppliers, 'suppliers'],
    ]) {
        if (key === 'suppliers') {
            assert.match(
                source,
                new RegExp(`<InventoryHubTabs hub="setup" current="${key}" />`),
            );
        }

        assert.doesNotMatch(source, /<InventoryHubLinks/);
        assert.doesNotMatch(source, /Price tier/);
        assert.doesNotMatch(
            source,
            /aria-label="Inventory and services settings"/,
        );
    }

    assert.doesNotMatch(catalogue, /Price tier/);
    assert.match(
        read('resources/js/components/settings/ClinicSettingsTabs.vue'),
        /href: '\/inventory-services-settings\/medicine-details'/,
    );
    // Owner, 19 Dec 2026: Supplier settings opens from a button on the Suppliers page, not a Setup pill.
    assert.match(
        read('resources/js/pages/Inventory/PurchasingSuppliers.vue'),
        /href="\/inventory-services-settings\/suppliers"/,
    );
});
