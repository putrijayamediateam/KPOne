import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');

test('The Active switch sends the opposite of the state the page shows NOW, on every confirm', () => {
    // Settings rebuild (owner, 31 Dec 2026): the switch and its question live on the Staff page.
    const s = read('resources/js/pages/Staff/Index.vue');
    assert.match(
        s,
        /status\.is_active = !person\.value\?\.isActive;\s+status\.patch\(/,
    );
    assert.match(s, /`\/staff\/\$\{person\.value\?\.id\}\/status`/);
});

test('The staff forms show the server refusal given under the key `assignment`', () => {
    const s = read('resources/js/components/staff/StaffForm.vue');
    // New staff, Branch access tab.
    assert.match(
        s,
        /<InputError\s+:message="err\('assignments'\) \?\? err\('assignment'\)"/,
    );
    // One branch's access.
    assert.match(s, /:message="err\('assignment'\) \|\| moreError"/);
});
