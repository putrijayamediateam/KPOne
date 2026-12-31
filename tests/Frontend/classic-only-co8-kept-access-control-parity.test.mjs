import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { compileScript, parse } from '@vue/compiler-sfc';
import { renderToString } from '@vue/server-renderer';
import ts from 'typescript';
import { createSSRApp, h } from 'vue';

// Classic only, CO-8: the Classic half of v2-access-control-parity, kept when its V2 page was removed.
// The Classic Access Control page is rendered with a snapshot of the real role catalogue
// (`fixtures/access-control-roles.json`) and must show each role's label, its exact permission names and the counts.
const require = createRequire(import.meta.url);
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const transpile = (code) =>
    ts.transpileModule(code, {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    }).outputText;
const labels = { exports: {} };
runInNewContext(transpile(read('resources/js/lib/displayLabels.ts')), {
    exports: labels.exports,
    require,
});
const words = { exports: {} };
runInNewContext(transpile(read('resources/js/lib/permission-words.ts')), {
    exports: words.exports,
    require,
});
// Every layout block is replaced by a stub that prints its text props and renders all of its slots.
const stub = (extra = {}) => ({
    inheritAttrs: false,
    props: ['label', 'value', 'detail', 'title', 'description', 'hint'],
    render() {
        const slots = Object.values(this.$slots).flatMap((slot) =>
            slot({ id: 'x', describedBy: undefined }),
        );

        return h('div', [
            this.label ? h('span', this.label) : null,
            this.value ? h('span', this.value) : null,
            this.detail ? h('span', this.detail) : null,
            this.title ? h('span', this.title) : null,
            this.description ? h('span', this.description) : null,
            ...slots,
        ]);
    },
    ...extra,
});
const icons = new Proxy({}, { get: () => stub() });
// The page opens on its Roles tab; `tab` opens it on another one.
const compile = (path, tab = 'roles') => {
    const module = { exports: {} };
    const code = compileScript(
        parse(read(path).replace("ref('roles')", `ref('${tab}')`)).descriptor,
        {
            id: path,
            inlineTemplate: true,
        },
    ).content;
    runInNewContext(transpile(code), {
        exports: module.exports,
        require: (name) => {
            if (name === '@inertiajs/vue3') {
                return { Head: stub(), usePage: () => ({ props: {} }) };
            }

            if (name === '@lucide/vue') {
                return icons;
            }

            if (name === '@/lib/displayLabels') {
                return labels.exports;
            }

            if (name === '@/lib/permission-words') {
                return words.exports;
            }

            // Settings rebuild (owner, 31 Dec 2026): the search box, tabs and lists render as stubs; the blue card prints its lines.
            if (name.startsWith('@/components/')) {
                return new Proxy(
                    { __esModule: true, default: stub() },
                    { get: (value, key) => value[key] ?? stub() },
                );
            }

            return require(name);
        },
    });

    return module.exports.default;
};
const classic = compile('resources/js/pages/AccessControl/Index.vue');
const compare = compile(
    'resources/js/pages/AccessControl/Index.vue',
    'compare',
);
const roles = JSON.parse(
    readFileSync(
        new URL('./fixtures/access-control-roles.json', import.meta.url),
        'utf8',
    ),
);
const allPermissions = [...new Set(roles.flatMap((role) => role.permissions))];
const render = async (page, props) =>
    renderToString(createSSRApp({ render: () => h(page, props) }));
const flat = (html) =>
    html
        .replace(/<[^>]+>/g, ' ')
        .replace(/&quot;/g, '"')
        .replace(/\s+/g, ' ');
const names = (html) =>
    [...html.matchAll(/\b[a-z_]+(?:\.[a-z_]+)+\b/g)].map((m) => m[0]);

test('the fixture is the real catalogue: the TV account is display-only and holds no audit permission', () => {
    const tv = roles.find((role) => role.name === 'queue_display');

    assert.ok(tv.permissions.length <= 10);
    assert.ok(!tv.permissions.includes('audit.view.organisation'));
    assert.ok(
        roles
            .find((role) => role.name === 'director')
            .permissions.includes('audit.view.organisation'),
    );
    assert.ok(
        roles.find((role) => role.name === 'director').permissions.length >=
            roles.find((role) => role.name === 'ca').permissions.length,
    );
});

test('the comparison shows every permission of the whole catalogue once, and every role', async () => {
    const html = await render(compare, { roles, permissions: allPermissions });

    assert.deepEqual([...names(html)].sort(), [...allPermissions].sort());

    for (const role of roles) {
        assert.ok(
            flat(html).includes(labels.exports.formatRoleLabel(role.name)),
        );
    }
});

// Settings rebuild (owner, 31 Dec 2026): the chosen role shows plain words by menu; the exact codes are on the Compare roles tab.
test('for every real role, the page shows its label, its count and exactly its permission names', async () => {
    for (const role of roles) {
        const props = { roles: [role], permissions: role.permissions };
        const a = flat(await render(classic, props));
        const label = labels.exports.formatRoleLabel(role.name);
        const count = new Set(role.permissions).size;

        assert.ok(a.includes(label), `${role.name}: label ${label}`);
        assert.ok(a.includes(`${count} permissions`), `${role.name}: ${count}`);

        const b = await render(compare, props);

        assert.deepEqual(
            [...names(b)].sort(),
            [...new Set(role.permissions)].sort(),
            `names for ${role.name}`,
        );
        assert.equal((b.match(/aria-label="Yes"/g) ?? []).length, count);
    }
});

test('every permission belongs to one menu group and has plain words', () => {
    const { MODULE_ORDER, moduleOf, plain, scopeOf } = words.exports;

    for (const permission of allPermissions) {
        assert.ok(MODULE_ORDER.includes(moduleOf(permission)), permission);
        assert.ok(plain(permission).trim(), permission);
        assert.ok(scopeOf(permission).trim(), permission);
    }
});
