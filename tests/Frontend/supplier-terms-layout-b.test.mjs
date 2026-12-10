import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

// Page review 67 (owner pick 9 Dec 2026, layout B): blue search card, full-width list, one pop-up form.
const page = readFileSync(
    'resources/js/pages/Inventory/SupplierTerms.vue',
    'utf8',
);

test('a blue card holds the search, the status switch, the links and About this page', () => {
    const hero = page.slice(
        page.indexOf('data-testid="terms-hero"'),
        page.indexOf('aria-label="Price list"'),
    );
    assert.match(hero, /role="search"/);
    assert.match(hero, /remember="inventory-supplier-terms-status"/);
    // Reorder suggestions is already a hub tab, so the card links only to SKUs (owner, 9 Dec 2026).
    assert.doesNotMatch(hero, /reorder-suggestions/);
    assert.match(
        hero,
        /variant="outline"[\s\S]{0,160}href="\/inventory\/skus"/,
    );
    assert.match(hero, /:aria-expanded="aboutOpen"/);
    assert.match(hero, /v-show="aboutOpen"[\s\S]*data-testid="hub-page-note"/);
    assert.doesNotMatch(page, /<aside/);
});

test('Add and Edit open the same form in a pop-up with Save at its bottom', () => {
    assert.match(page, /data-testid="terms-add"[\s\S]{0,40}@click="openAdd"/);
    assert.match(page, /<Dialog\s+v-if="terms\.canManage"\s+:open="formOpen"/);
    assert.match(
        page,
        /startEdit = \(row: Row\) => \{\s*editing\.value = row\.publicId;\s*formOpen\.value = true;/,
    );
    const dialog = page.slice(page.indexOf('<Dialog'));
    assert.match(dialog, /type="submit"[\s\S]{0,260}data-testid="terms-save"/);
    assert.match(dialog, /@click="closeForm\(false\)"[\s\S]{0,40}Cancel/);
    assert.doesNotMatch(page, /at the top to save/);
    assert.doesNotMatch(page, /form="terms-form"/);
});

test('the list is one soft card', () => {
    assert.match(
        page,
        /rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white\/5"\s+aria-label="Price list"/,
    );
    assert.doesNotMatch(page, /rounded-\[14px\] border bg-card/);
});
