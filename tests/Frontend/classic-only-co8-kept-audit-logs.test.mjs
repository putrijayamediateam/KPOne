import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { compileScript, parse } from '@vue/compiler-sfc';
import { renderToString } from '@vue/server-renderer';
import ts from 'typescript';
import { createSSRApp, h } from 'vue';

// Classic only, CO-8: the Classic half of v2-audit-logs, kept when its V2 page was removed (synthetic data only).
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
runInNewContext(transpile(read('resources/js/lib/audit-words.ts')), {
    exports: words.exports,
    require,
});
const stub = () => ({
    inheritAttrs: false,
    props: ['label', 'title', 'description', 'hint', 'href', 'emptyMessage'],
    render() {
        const slots = Object.values(this.$slots).flatMap((slot) =>
            slot({ id: 'x', describedBy: undefined }),
        );

        return h('div', { 'data-href': this.href }, [
            this.label ? h('span', this.label) : null,
            this.title ? h('span', this.title) : null,
            this.description ? h('span', this.description) : null,
            ...slots,
        ]);
    },
});
const icons = new Proxy({}, { get: () => stub() });
// `edit` opens one row's pop-up; the page starts with it closed.
const compile = (path, edit = (source) => source) => {
    const module = { exports: {} };
    const code = compileScript(parse(edit(read(path))).descriptor, {
        id: path,
        inlineTemplate: true,
    }).content;
    runInNewContext(transpile(code), {
        exports: module.exports,
        require: (name) => {
            if (name === '@inertiajs/vue3') {
                return {
                    Head: stub(),
                    Link: stub(),
                    router: { get: () => undefined },
                    usePage: () => ({ props: {} }),
                };
            }

            if (name === '@lucide/vue') {
                return icons;
            }

            if (name === '@/lib/displayLabels') {
                return labels.exports;
            }

            if (name === '@/lib/audit-words') {
                return words.exports;
            }

            if (name === '@/composables/usePageCrumbs') {
                return { usePageCrumbs: () => undefined };
            }

            if (name === '@/components/ui/badge') {
                return { Badge: stub() };
            }

            if (name === '@/components/ui/button') {
                return { Button: stub() };
            }

            if (name === '@/components/ui/card') {
                return Object.fromEntries(
                    [
                        'Card',
                        'CardContent',
                        'CardDescription',
                        'CardHeader',
                        'CardTitle',
                    ].map((key) => [key, stub()]),
                );
            }

            if (name === '@/components/ui/date-field') {
                return { DateField: stub() };
            }

            if (name === '@/components/ui/input') {
                return { Input: stub() };
            }

            if (name === '@/components/ui/select') {
                return { OperationalSelect: stub() };
            }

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
const classic = compile('resources/js/pages/AuditLogs/Index.vue');
const flat = (html) =>
    html
        .replace(/<!--[\s\S]*?-->/g, '')
        .replace(/<[^>]+>/g, ' ')
        .replace(/&quot;/g, '"')
        .replace(/\s+/g, ' ');
const render = async (page, props) =>
    flat(
        await renderToString(
            createSSRApp({
                render: () =>
                    h(page, {
                        filters: {
                            from: null,
                            to: null,
                            event: null,
                            actor: null,
                            branch: null,
                        },
                        branchOptions: [],
                        staffOptions: [],
                        eventCodes: [],
                        ...props,
                    }),
            }),
        ),
    );
const logs = {
    total: 51,
    prev_page_url: '/audit-logs?page=1',
    next_page_url: '/audit-logs?page=3',
    data: [
        {
            id: 11,
            event: 'queue.called',
            actor: 'Synthetic Doctor With A Very Long Display Name Indeed',
            branch: 'CHERAS',
            subjectType: 'QueueEntry',
            subjectId: 7,
            occurredAt: '2026-11-05T09:16:00Z',
            roleNames: ['resident_doctor'],
            detail: 'Via Call next, from the Queue board',
        },
        {
            id: 12,
            event: 'staff.updated',
            actor: 'Synthetic Admin',
            branch: null,
            subjectType: 'User',
            subjectId: null,
            occurredAt: '2026-11-05T08:00:00Z',
            roleNames: [],
        },
        {
            id: 13,
            event: 'access.role.attached',
            actor: 'Synthetic Director',
            branch: 'PUCHONG',
            subjectType: null,
            subjectId: null,
            occurredAt: '2026-11-04T01:00:00Z',
            roleNames: ['ca'],
        },
    ],
};

// Settings rebuild (owner, 31 Dec 2026), pick A: the list by day says who, what, where and when; a row opens every field in a pop-up.
test('Audit logs shows each event in the list, every field in its pop-up, and the total from the props', async () => {
    const list = await render(classic, { logs });

    for (const [index, log] of logs.data.entries()) {
        const popup = await render(
            compile('resources/js/pages/AuditLogs/Index.vue', (source) => {
                assert.match(source, /log = ref<Log \| null>\(null\)/);

                return source.replace(
                    'log = ref<Log | null>(null)',
                    `log = ref<Log | null>(props.logs.data[${index}])`,
                );
            }),
            { logs },
        );
        const roleNames = log.roleNames.map(labels.exports.formatRoleLabel);
        const time = new Intl.DateTimeFormat('en-MY', {
            timeStyle: 'short',
            timeZone: 'Asia/Kuala_Lumpur',
        }).format(new Date(log.occurredAt));

        for (const part of [
            words.exports.plainEvent(log.event),
            ...roleNames,
            log.actor,
            log.branch ?? 'All branches',
            time,
        ]) {
            assert.ok(list.includes(part), `list: ${part}`);
            assert.ok(popup.includes(part), `pop-up: ${part}`);
        }

        for (const part of [
            log.event,
            ...(log.detail ? [log.detail] : []),
            ...(log.subjectType
                ? [
                      log.subjectType +
                          (log.subjectId ? ` #${log.subjectId}` : ''),
                  ]
                : []),
        ]) {
            assert.ok(popup.includes(part), `pop-up: ${part}`);
        }
    }

    assert.ok(list.includes('51 records'));
});
