// Classic only, CO-8: the Classic half of v2-access-control, kept when its V2 page was removed.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const classic = read('resources/js/pages/AccessControl/Index.vue');
const tight = (s) => s.replace(/\s+/g, '');

test('User access takes roles and permissions as props and shows the counts and role labels', () => {
    for (const piece of [
        'type Role = { id: number; name: string; permissions: string[] };',
        'roles: Role[];',
        'permissions: string[];',
        "import { formatRoleLabel } from '@/lib/displayLabels';",
        'formatRoleLabel(r.name)',
        'new Set(r.permissions).size',
    ]) {
        assert.ok(
            tight(classic).includes(tight(piece)),
            `User access lacks ${piece}`,
        );
    }
});

// Settings rebuild (owner, 31 Dec 2026), pick A: roles left, the chosen role right, and the full comparison on its own tab. Read only.
test('User access keeps the role list, the comparison and the scopes, and changes nothing', () => {
    for (const text of [
        "label: 'Roles'",
        "label: 'Compare roles'",
        'permissions`',
        'scopeOf(p)',
        'Authority over staff',
    ]) {
        assert.ok(
            tight(classic).includes(tight(text)),
            `User access lacks: ${text}`,
        );
    }

    assert.doesNotMatch(classic, /router\.|useForm|<form/);
});
