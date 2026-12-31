import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// UX-15 (design debt DD-17): Staff Experience's own pages drew their own title in their own size
// (Clinic Management at text-lg). They now start with the shared PageHeader, which renders the one h1.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const template = (path) => {
    const source = read(path);

    return source.slice(source.indexOf('<template>'));
};
const pages = [
    'resources/js/pages/Staff/Index.vue',
    'resources/js/pages/ClinicManagement/Index.vue',
];

test('UX-15: each Staff Experience page has exactly one title, from PageHeader', () => {
    for (const page of pages) {
        const source = read(page);
        const body = template(page);

        assert.match(
            source,
            /import \{ PageHeader \} from '@\/components\/ui\/page-header';/,
            page,
        );
        assert.equal((body.match(/<PageHeader\b/g) ?? []).length, 1, page);
        assert.doesNotMatch(body, /<h1\b/, page);
    }
});

test('UX-15: the chosen person keeps the status, the wrapping email and each action with its permission check', () => {
    // Settings rebuild (owner, 31 Dec 2026): the list and the chosen person are one page.
    const page = read('resources/js/pages/Staff/Index.vue');
    const body = template('resources/js/pages/Staff/Index.vue');
    assert.match(page, /person\.value\?\.isActive \? 'Active' : 'Inactive'/);
    assert.match(
        read('resources/js/components/staff/StaffBody.vue'),
        /\['Work email', p\.email\]/,
    );

    // Aiman: the move must keep each action's permission check, not only its label.
    for (const [can, action] of [
        ['update', 'Edit profile'],
        ['manageRoles', 'Manage roles'],
        ['manageStatus', "'Deactivate' : 'Activate'"],
    ]) {
        // Beside the list, and in the phone's pop-up.
        const checks = body.match(
            new RegExp(
                `<(?:button|Button)\\s[^>]*v-if="person\\.can\\.${can}"`,
                'g',
            ),
        );
        assert.equal(checks?.length, 2, can);
        assert.ok(body.includes(action), action);
    }
});

test('UX-15: Create staff stays an action of the directory header, shown only when allowed', () => {
    const body = template('resources/js/pages/Staff/Index.vue');
    assert.match(
        body,
        /<Teleport v-if="canCreate" defer to="#settings-actions"\s*><Button @click="mode = 'create'"/,
    );
    assert.match(body, /v-if="canCreate && options && mode === 'create'"/);
});

test('UX-15: PageHeader slots are optional and keep one h1 either way', () => {
    const source = read(
        'resources/js/components/ui/page-header/PageHeader.vue',
    );

    assert.match(source, /v-if="\$slots\['title-extra'\]"/);
    assert.match(source, /<slot name="title-extra" \/>/);
    assert.match(
        source,
        /v-if="description \|\| \$slots\.description"[\s\S]*<slot name="description">\{\{ description \}\}<\/slot>/,
    );
    // The two h1 branches are v-if / v-else, so only one renders.
    assert.equal((source.match(/<h1\b/g) ?? []).length, 2);
    assert.match(source, /<h1\s+v-else/);
});
