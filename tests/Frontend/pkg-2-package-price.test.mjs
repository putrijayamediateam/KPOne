import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// PKG-2 (owner, 14 Dec 2026; docs/teams/catalogue-settings/PACKAGE-DESIGN.md).
const page = readFileSync('resources/js/pages/Catalogue/Packages.vue', 'utf8');

test('the package price is published through the confirmed price step with its version and branch', () => {
    assert.match(page, /`\/catalogue\/packages\/\$\{row\.publicId\}\/price`/);
    assert.match(page, /expected_version: cell\.value\.version/);
    assert.match(page, /expected_branch_id: activeBranchId/);
    assert.match(page, /title="\s*pendingPrice\?\.confirmNotLower/);
});

test('a price not lower than the items is published only after a second confirmation', () => {
    assert.match(page, /if \(errors\.confirm_not_lower\)/);
    assert.match(page, /confirmNotLower: true/);
    assert.match(page, /'Publish anyway'/);
});

test('only package managers see New package, Edit and Archive', () => {
    assert.match(page, /v-if="canManage"\s+data-testid="package-new"/);
    assert.match(page, /<div v-if="canManage" class="flex gap-2">/);
});
