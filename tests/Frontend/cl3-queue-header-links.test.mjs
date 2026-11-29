import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/Queue/Index.vue', import.meta.url),
    'utf8',
);

test('the queue header links to Visits today and the TV settings only for the permissions those pages require', () => {
    assert.match(
        page,
        /permissions\.includes\('visits\.view\.branch'\)\s*\?\s*\{ href: '\/registration', label: 'Visits today' \}/,
    );
    assert.match(
        page,
        /'queue_display\.manage\.organisation',\s*'queue_display\.manage\.branch'/,
    );
    assert.match(
        page,
        /href: '\/queue-display-settings', label: 'Waiting-room TV'/,
    );
    assert.match(page, /v-if="headerLinks\.length > 0"/);
});

test('the header links are plain navigation: no request, no state change', () => {
    const block = page.slice(
        page.indexOf('const headerLinks'),
        page.indexOf('const headerLinks') + 700,
    );
    assert.doesNotMatch(block, /router\.(post|put|patch|delete)/);
});

test('behaviour: a role without either permission sees no header links; each link follows its own permission', async () => {
    const ts = (await import('typescript')).default;
    const start = page.indexOf('const headerLinks = computed(() => {');
    const end = page.indexOf('\n});', start) + 4;
    const body = page.slice(start, end).replace('const headerLinks = ', '');
    const js = ts.transpileModule(`const fn = ${body}; export default fn;`, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    }).outputText;
    const links = async (permissions) => {
        const run = new Function(
            'computed',
            'usePage',
            `${js.replace('export default fn;', '')}; return fn;`,
        );

        return run(
            (getter) => getter,
            () => ({ props: { auth: { permissions } } }),
        )();
    };
    assert.deepEqual(await links([]), []);
    assert.deepEqual(await links(['patients.view.organisation']), []);
    assert.deepEqual(
        (await links(['visits.view.branch'])).map((l) => l.label),
        ['Visits today'],
    );
    assert.deepEqual(
        (await links(['queue_display.manage.branch'])).map((l) => l.label),
        ['Waiting-room TV'],
    );
    assert.deepEqual(
        (
            await links([
                'visits.view.branch',
                'queue_display.manage.organisation',
            ])
        ).map((l) => l.label),
        ['Visits today', 'Waiting-room TV'],
    );
});
