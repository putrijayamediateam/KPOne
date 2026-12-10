// Owner, 9 Dec 2026: a row that opens a record opens from anywhere in the row (useRowLink), not only from its name.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const source = read('resources/js/composables/useRowLink.ts');

const harness = () => {
    const body = source
        .slice(source.indexOf('const OWN_CONTROLS'))
        .replace(
            /export function openRow\([\s\S]*?\) \{/,
            'function openRow(event, href, newTab = false) {',
        )
        .replace(
            'const target = event.target as HTMLElement | null;',
            'const target = event.target;',
        );
    const calls = { visits: [], opened: [] };
    const window = {
        selection: '',
        getSelection: () => ({ toString: () => window.selection }),
        open: (href) => calls.opened.push(href),
    };
    const router = { visit: (href) => calls.visits.push(href) };
    const openRow = new Function(
        'router',
        'window',
        `${body}; return openRow;`,
    )(router, window);

    return { openRow, calls, window };
};
const target = (control) => ({
    closest: (selector) => (control && selector.includes(control) ? {} : null),
});

test('a click on the row opens the record; its own links, buttons and boxes keep their behaviour', () => {
    const { openRow, calls } = harness();
    openRow({ target: target(null) }, '/hr/records/1');
    openRow({ target: target('button') }, '/hr/records/2');
    openRow({ target: target('a') }, '/hr/records/3');
    openRow({ target: target('[role="checkbox"]') }, '/hr/records/4');
    openRow({ target: target(null) }, null);
    assert.deepEqual(calls.visits, ['/hr/records/1']);
});

test('selecting text does not open, and Ctrl or Cmd click opens a new tab', () => {
    const { openRow, calls, window } = harness();
    window.selection = 'Trial';
    openRow({ target: target(null) }, '/hr/records/1');
    window.selection = '';
    openRow({ target: target(null), ctrlKey: true }, '/hr/records/2');
    openRow({ target: target(null), metaKey: true }, '/hr/records/3');
    assert.deepEqual(calls.visits, []);
    assert.deepEqual(calls.opened, ['/hr/records/2', '/hr/records/3']);
});

test('Staff files: phone cards and My payslips open from anywhere in the row; the name stays a link', () => {
    const records = read('resources/js/pages/HR/Records.vue').replace(
        /\s+/g,
        ' ',
    );
    assert.match(
        records,
        /data-test="file-card" @click="openRow\(\$event, `\/hr\/records\/\$\{row\.id\}`\)"/,
    );
    assert.match(
        records,
        /data-test="my-payslip" @click="openRow\(\$event, `\/hr\/payslips\/\$\{p\.id\}`\)"/,
    );
    assert.match(
        records,
        /v-for="row in shownRows" :key="row\.id" class="cursor-pointer/,
    );
});

test('a row whose own link opens a printable copy in a new tab opens that tab too', () => {
    const { openRow, calls } = harness();

    openRow({ target: target(null) }, '/visits/1/medical-certificates/2', true);
    assert.deepEqual(calls.opened, ['/visits/1/medical-certificates/2']);
    assert.deepEqual(calls.visits, []);
});

test('a row with no record page can run a callback instead, after the same checks and never in a new tab', () => {
    const { openRow, calls, window } = harness();
    const opened = [];
    const open = () => opened.push('edit');

    openRow({ target: target(null), ctrlKey: true }, open, true);
    openRow({ target: target('button') }, open);
    window.selection = 'Trial';
    openRow({ target: target(null) }, open);
    assert.deepEqual(opened, ['edit']);
    assert.deepEqual(calls.opened, []);
    assert.deepEqual(calls.visits, []);
});
