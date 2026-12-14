import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// PKG-1 (owner, 14 Dec 2026; docs/teams/catalogue-settings/PACKAGE-DESIGN.md).
const page = readFileSync('resources/js/pages/Catalogue/Packages.vue', 'utf8');
const hubs = readFileSync('resources/js/lib/inventory-hubs.ts', 'utf8');

test('the Catalogue hub shows a Package tab only to holders of the package permission', () => {
    assert.match(
        hubs,
        /key: 'packages',\s+label: 'Package',\s+href: '\/catalogue\/packages',\s+anyOf: \['catalogue\.packages\.manage\.organisation'\]/,
    );
    assert.match(
        page,
        /<InventoryHubTabs hub="catalogue" current="packages" \/>/,
    );
});

test('the package page sends a version and a request key, and says a package with no rules is never suggested', () => {
    assert.match(page, /idempotency_key: crypto\.randomUUID\(\)/);
    assert.match(page, /lock_version: row\.lockVersion/);
    assert.match(page, /No rules: never suggested automatically/);
    assert.match(page, /Self-pay only/);
    // Prices arrive in PKG-2; this page must not invent one.
    assert.doesNotMatch(page, /RM\s?\d/);
});
