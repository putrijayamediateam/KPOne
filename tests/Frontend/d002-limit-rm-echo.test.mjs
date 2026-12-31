import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { compileScript, parse } from '@vue/compiler-sfc';
import { renderToString } from '@vue/server-renderer';
import ts from 'typescript';
import { createSSRApp, h } from 'vue';

const require = createRequire(import.meta.url);
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const source = read('resources/js/pages/BillingApprovalLimits/Index.vue');
// The page's props come from a type file, which the compiler does not read here: put the types in the page.
const withTypes = (source) =>
    source.replace(
        /import type [^;]*from '@\/types\/approval-limits';/,
        read('resources/js/types/approval-limits.ts').replaceAll('export ', ''),
    );
const transpile = (code) =>
    ts.transpileModule(code, {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    }).outputText;
const money = { exports: {} };
runInNewContext(transpile(read('resources/js/types/billing.ts')), {
    exports: money.exports,
    require,
});
const module = { exports: {} };
const posts = [];
const compile = compileScript(parse(withTypes(source)).descriptor, {
    id: 'd002-echo',
    inlineTemplate: true,
}).content;
const stub = {
    render() {
        return h('div', this.$slots.default?.());
    },
};
// A closed pop-up draws nothing.
const hidden = { render: () => null };
runInNewContext(transpile(compile), {
    exports: module.exports,
    require: (name) => {
        if (name === '@inertiajs/vue3') {
            // Page review 120 (9 Dec 2026): the page now sets its title and opens a row from anywhere (stubs only).
            return {
                Head: stub,
                router: { post: (...args) => posts.push(args) },
            };
        }

        if (name === '@/composables/useRowLink') {
            return { openRow: () => undefined };
        }

        if (name === '@/types/billing') {
            return money.exports;
        }

        if (name.startsWith('@/components/')) {
            return {
                default: stub,
                Button: stub,
                Dialog: hidden,
                DialogContent: hidden,
                DialogDescription: hidden,
                DialogTitle: hidden,
                PageHeader: stub,
            };
        }

        return require(name);
    },
});
const propsFor = (value) => ({
    branch: { id: 7, name: 'Synthetic Echo Branch' },
    adjustmentThreshold: { configured: false, limitSen: null, lockVersion: 0 },
    approvers: [
        {
            id: 17,
            name: 'Synthetic Approver',
            email: 'approver@echo.test',
            canPanelApprove: true,
            canDefermentApprove: true,
            panelLimitSen: value,
            defermentLimitSen: value,
        },
    ],
});
const render = (props) =>
    renderToString(
        createSSRApp({ render: () => h(module.exports.default, props) }),
    );

// Page 10 (owner, 28 Dec 2026): limits are shown and typed in ringgit like the prototype; the server still gets sen.
for (const [label, value, expected] of [
    ['ordinary limit', 5000, 'RM 50.00 per invoice'],
    ['zero', 0, 'RM 0.00 per invoice'],
    ['one sen', 1, 'RM 0.01 per invoice'],
    ['large maximum', 999999999999, 'RM 9,999,999,999.99 per invoice'],
]) {
    test(`D002 both limits show ${label} in ringgit without modifying props or posting`, async () => {
        const props = propsFor(value);
        const before = structuredClone(props);
        const html = await render(props);
        assert.equal(html.split(expected).length - 1, 2);
        assert.doesNotMatch(html, /\bsen\b/);
        assert.deepEqual(props, before);
        assert.equal(posts.length, 0);
    });
}

test('D002 an empty limit reads Cannot approve yet and an invalid value never shows a misleading amount', async () => {
    // Settings rebuild (owner, 29 Dec 2026): without a limit the person cannot approve, so the page says that.
    assert.match(await render(propsFor(null)), /Cannot approve yet/);

    for (const value of ['', ' ', '-1', '1.5', '1e3', 'NaN', 'abc', '5,000']) {
        assert.doesNotMatch(await render(propsFor(value)), /RM/);
    }
});

test('D002 ringgit typed becomes whole sen, up to the same maximum as before', () => {
    const { toSen } = money.exports;

    for (const [typed, sen] of [
        ['50', '5000'],
        ['50.5', '5050'],
        ['0.01', '1'],
        ['0', '0'],
        ['9999999999.99', '999999999999'],
    ]) {
        assert.equal(toSen(typed), sen);
    }

    for (const typed of [
        '',
        '-1',
        '1.555',
        '1e3',
        'abc',
        '5,000',
        '10000000000',
    ]) {
        assert.equal(toSen(typed), null, typed);
    }
});

test('D002 saved sen, routes and permission visibility stay pinned', async () => {
    assert.match(source, /limit_sen: toSen\(amounts\[capability\]\)/);
    assert.match(source, /capability,\s*limit_sen:/);
    assert.match(source, /'\/billing-approval-limits',/);
    assert.match(source, /'\/billing-approval-limits\/clear',/);
    const props = propsFor(5000);
    props.approvers[0].canPanelApprove = false;
    props.approvers[0].canDefermentApprove = false;
    const html = await render(props);
    assert.doesNotMatch(html, /per invoice/);
    assert.equal(html.split('No permission').length - 1, 2);
    assert.match(source, /No Panel approval permission/);
    assert.match(source, /No Pay later approval permission/);
});
