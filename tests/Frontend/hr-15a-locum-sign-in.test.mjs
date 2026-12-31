import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// HR-15a locum sign-ins (HR-PLAN 21.3; B.E.R.N.I.S.S for the owner, 2026-11-10).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const file =
    read('resources/js/pages/HR/StaffFile.vue') +
    read('resources/js/composables/hr/useStaffFilePage.ts');
const staff = read('resources/js/pages/Staff/Index.vue');

test('a locum file asks for a sign-in by email and HR creates no account', () => {
    assert.match(file, /data-test="locum-sign-in"/);
    assert.match(file, /Email the locum will sign in with/);
    assert.match(file, /`\/hr\/records\/\$\{w\.value\.id\}\/sign-in`/);
    assert.match(file, /HR creates no\s+account\./);
    assert.match(file, /title="Cancel the sign-in request\?"/);
});

test('the Staff page links a locum account, only for whoever may create staff accounts', () => {
    // Settings rebuild (owner, 31 Dec 2026): HR's requests are one tab of the Staff page.
    assert.match(staff, /props\.locumSignIns\?\.requests \?\? \[\]/);
    assert.match(staff, /`\/staff\/locum-sign-ins\/\$\{request\.id\}\/link`/);
    assert.match(staff, /: 'Role: Locum'/);
    // Link shows only once the account exists; a refusal is said in the pop-up.
    assert.match(staff, /v-if="r\.kind === 'account' \|\| r\.account"/);
    assert.match(staff, /user_id: request\.account\.id/);
    assert.match(staff, /:error="settleError"/);
});
