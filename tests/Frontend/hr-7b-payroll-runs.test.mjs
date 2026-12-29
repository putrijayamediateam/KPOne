import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

// HR-7b payroll runs (HR-PLAN section 16; approved by B.E.R.N.I.S.S for the owner, 2026-11-06).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const files = {
    run: 'resources/js/pages/HR/PayrollRun.vue',
    steps: 'resources/js/components/hr/payroll/MonthSteps.vue',
    people: 'resources/js/components/hr/payroll/CheckPeople.vue',
    pay: 'resources/js/components/hr/payroll/CheckPay.vue',
    tab: 'resources/js/components/hr/payroll/RunsTab.vue',
    page: 'resources/js/pages/HR/Payroll.vue',
};
// The Payroll page, the Runs tab and the run page keep their scripts in shared composables (V2 Payroll); the templates are
// still read from the .vue files.
const composables = {
    tab: 'resources/js/composables/hr/useRunsTab.ts',
    page: 'resources/js/composables/hr/usePayrollPage.ts',
    run: 'resources/js/composables/hr/usePayrollRunPage.ts',
    steps: 'resources/js/composables/hr/usePayrollRunPage.ts',
};
const source = Object.fromEntries(
    Object.entries(files).map(([k, p]) => [
        k,
        composables[k] ? `${read(p)}\n${read(composables[k])}` : read(p),
    ]),
);
const types = read('resources/js/components/hr/payroll/types.ts');
const template = (key) => parse(read(files[key])).descriptor.template.content;

test('the run page and the Runs tab compile', () => {
    for (const [key, path] of Object.entries(files)) {
        assert.deepEqual(
            compileTemplate({ id: key, source: template(key), filename: path })
                .errors,
            [],
            path,
        );
    }
});

test('the run page carries the accountant line and shows money only with myr()', () => {
    assert.match(template('run'), /<AccountantNote \/>/);

    for (const key of ['steps', 'people', 'pay']) {
        assert.match(source[key], /import \{ myr \} from '@\/types\/billing';/);
        assert.doesNotMatch(source[key], /toFixed\(|\/ 100\b|parseFloat\(/);
    }

    assert.doesNotMatch(source.run, /toFixed\(|\/ 100\b|parseFloat\(/);
    assert.doesNotMatch(source.tab, /toFixed\(|\/ 100\b|parseFloat\(/);
});

test('each person is a card that opens as a whole, with one stop for the keyboard (owner pick B, 29 Dec 2026)', () => {
    assert.match(template('people'), /data-test="run-person"/);
    assert.match(template('people'), /after:absolute after:inset-0/);
    assert.match(
        template('people'),
        /:aria-label="`Check pay of \$\{p\.name\}`"/,
    );
    assert.match(template('people'), /max-lg:min-h-11/);
});

test('each step is a confirmed POST and Lock run asks first', () => {
    assert.match(source.run, /router\.post\(/);
    assert.match(source.steps, /OperationalConfirmDialog/);
    assert.match(source.run, /label: 'Lock run'/);
    assert.match(source.run, /label: 'Approve and lock'/);
    assert.match(source.run, /After this nothing in it changes/);
    assert.match(source.run, /idempotency_key/);
    assert.match(source.run, /expected_lock_version/);
    assert.doesNotMatch(source.run, /\bfetch\(|axios/);
});

test('Payroll has a Runs tab, and Pay profiles stays the default', () => {
    assert.match(source.page, /RunsTab/);
    assert.match(types, /RunStatus/);
    assert.match(types, /runWords/);
});

test('no page in this slice sends messages or exports anything', () => {
    for (const key of Object.keys(files)) {
        assert.doesNotMatch(
            source[key],
            /download|\.csv|whatsapp|mailto:|sms:/i,
            files[key],
        );
    }
});

test('the only approver left sees why the draft steps are off, and Prepare run too', () => {
    assert.match(source.steps, /draftRefusal \?\? props\.run\.sendRefusal/);
    assert.match(template('steps'), /\|\| !!run\.draftRefusal/);
    assert.match(template('tab'), /\{\{ prepareRefusal \}\}/);
    assert.match(
        template('tab'),
        /:aria-describedby="\s*prepareRefusal \? 'prepare-refusal' : undefined\s*"/,
    );
});

test('Lock run is the primary step and never red (Daniel)', () => {
    const lock =
        template('steps').match(
            /<Button[^>]*data-test="run-lock"[^>]*>/s,
        )?.[0] ?? '';
    assert.ok(lock, 'Lock run button');
    assert.doesNotMatch(lock, /variant=|destructive/);
    assert.match(
        source.run,
        /key: 'employee', label: 'Employee contributions'/,
    );
});
