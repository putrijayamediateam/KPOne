// Classic only, CO-8: the Classic half of v2-staff-create, v2-staff-directory, v2-staff-edit and v2-staff-show,
// kept when their V2 pages were removed.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');

// Settings rebuild (owner, 31 Dec 2026): the four staff pages are one page with one form component.
const page = read('resources/js/pages/Staff/Index.vue');
const form = read('resources/js/components/staff/StaffForm.vue');
const sends = (mode) =>
    form.match(new RegExp(`\\n    ${mode}: (\\[[^\\]]*\\]|PROFILE)`))[1];
const PROFILE = ['name', 'email', 'staff_number', 'job_title', 'department_id'];

test('New staff sends the staff fields (v2-staff-create)', () => {
    assert.match(form, /form\.post\('\/staff'/);

    for (const key of [
        'credential_strategy',
        'password',
        'password_confirmation',
        'is_active',
        'roles',
        'assignments',
    ]) {
        assert.ok(sends('create').includes(`'${key}'`), key);
    }

    assert.match(sends('create'), /\.\.\.PROFILE/);
});

test('the staff list keeps its routes and actions (v2-staff-directory)', () => {
    for (const s of [
        "'/staff'",
        'selected: id',
        '/staff/account-requests/${request.id}/done',
        '/staff/locum-sign-ins/${request.id}/link',
        'expected_lock_version',
        'idempotency_key',
    ]) {
        assert.ok(page.includes(s), `page has ${s}`);
    }
});

test('Edit profile sends only the profile fields with PATCH /staff/{id} (v2-staff-edit)', () => {
    assert.match(form, /form\.patch\(`\/staff\/\$\{p\?\.id\}`, done\)/);
    assert.equal(sends('edit'), 'PROFILE');
    const profile = form.match(/const PROFILE: Field\[\] = \[([^\]]*)\]/)[1];
    assert.deepEqual(
        [...profile.matchAll(/'(\w+)'/g)].map((m) => m[1]),
        PROFILE,
    );
});

test('one staff member keeps every permission check and its requests (v2-staff-show)', () => {
    const body = read('resources/js/components/staff/StaffBody.vue');

    for (const can of ['update', 'manageRoles', 'manageStatus']) {
        assert.ok(page.includes(`person.can.${can}`), can);
    }

    assert.equal(body.match(/v-if="person\.can\.manageAccess"/g)?.length, 2);

    for (const request of [
        '`/staff/${p?.id}/roles`',
        '`/staff/${p?.id}/branch-assignments`',
        '`/staff/${p?.id}/branch-assignments/${a.id}`',
        '`/staff/${p?.id}/branch-assignments/${a?.id}/primary`',
        '`/staff/${p?.id}/branch-assignments/${a?.id}/end`',
    ]) {
        assert.ok(form.includes(request), request);
    }

    assert.match(
        page,
        /status\.patch\(`\/staff\/\$\{person\.value\?\.id\}\/status`/,
    );
});
