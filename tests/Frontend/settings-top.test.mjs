import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';

const source = readFileSync(
    new URL('../../resources/js/lib/settingsTop.ts', import.meta.url),
    'utf8',
);
const { settingsTopFor } = await import(
    `data:text/javascript,${encodeURIComponent(ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } }).outputText)}`
);

const pill = (title, ...hrefs) => ({
    title,
    href: hrefs[0],
    tabs: hrefs.map((href) => ({ title: href, href })),
});
const areas = [
    { key: 'today', sections: [{ title: 'My day' }] },
    {
        key: 'settings',
        sections: [
            {
                title: 'Clinic settings',
                pills: [
                    pill('Registration', '/registration-settings', '/links'),
                ],
            },
            {
                title: 'Staff and access',
                pills: [
                    pill('Staff', '/staff'),
                    pill('HR Policies', '/hr/leave?tab=settings'),
                ],
            },
        ],
    },
];

test('the Settings top shows on a menu page, with its menu and pill', () => {
    const top = settingsTopFor('/links?page=2', areas);
    assert.equal(top.menu.title, 'Clinic settings');
    assert.equal(top.pill.title, 'Registration');
    assert.equal(top.at, '/links');
});

test('a page below a tab, an HR page and other modules keep their own header', () => {
    for (const url of [
        '/hr/leave/33',
        '/hr/leave?tab=settings',
        '/hr/leave',
        '/my-day',
    ]) {
        assert.equal(settingsTopFor(url, areas), null, url);
    }

    assert.equal(settingsTopFor('/staff', []), null);
});

test('a pill whose addresses are one page shows no small tabs', () => {
    const top = readFileSync(
        new URL(
            '../../resources/js/components/settings/SettingsTop.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(top, /v-if="pill\.tabs\.length > 1 && !pill\.stacked"/);
});

test('one staff member and a website draft keep the Settings top of their page', () => {
    assert.equal(settingsTopFor('/staff/33', areas).at, '/staff');
    assert.equal(settingsTopFor('/staffing', areas), null);
});
