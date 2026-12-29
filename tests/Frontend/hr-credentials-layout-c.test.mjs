// Credentials as one list (owner, 28 Dec 2026, HR prototype Idea 24; built 29 Dec). Replaces layout C of 9 Dec.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/HR/Credentials.vue');
const composable = read('resources/js/composables/hr/useCredentialsPage.ts');
const flat = page.replace(/\s+/g, ' ');

test('one list: tiles, pills with counts, sort and filters, the whole row opens the check or the person', () => {
    assert.match(
        flat,
        /<HrHubTabs hub="people" current="credentials" :own="own" :waiting="register\?\.summary\.waiting" \/>/,
    );
    assert.match(flat, /Warnings only: nothing here stops clinical work\./);
    assert.match(page, /data-test="credential-tiles"/);
    assert.match(page, /data-test="register-pills"/);
    assert.match(page, /data-test="credential-sort"/);
    assert.match(flat, /<HrFormDialog[^>]*v-model:open="filtersOpen"/);
    assert.match(flat, /data-test="register-row" @click="openLine\(l\)"/);
    assert.match(flat, /data-test="enter-record" @click="startEnter"/);
});

test('credential types: a table; Add a credential type opens a pop-up that closes on save', () => {
    assert.match(page, /data-test="add-type-open"/);
    assert.match(flat, /<HrFormDialog v-model:open="addOpen"/);
    assert.match(
        flat,
        /@submit\.prevent=" ?addType\(\(\) => \(addOpen = false\)\) ?"/,
    );
    assert.match(composable, /const addType = \(onSaved\?: \(\) => void\)/);
    assert.match(composable, /onSaved\?\.\(\);/);
    assert.match(flat, /<PolicyTable v-else caption="Credential types"/);
});
