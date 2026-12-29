import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

// HR-7d MTD (PCB) worked out by KPJaya (HR-PLAN section 18; the owner's "start the HR-7d build", 2026-11-07).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const files = {
    sheet: 'resources/js/components/hr/payroll/MtdScheduleSheet.vue',
    profile: 'resources/js/components/hr/payroll/ProfileSheet.vue',
    payroll: 'resources/js/pages/HR/Payroll.vue',
    // One person's pay is its own pop-up since 29 Dec 2026 (owner pick B).
    run: 'resources/js/components/hr/payroll/CheckPay.vue',
};
// The page's script lives in its shared composable (V2 Payroll); the template is still read from the page.
// The sheets' scripts live in shared composables (V2 Payroll); their templates are still read from the .vue files.
const sheetComposables = {
    profile: 'resources/js/composables/hr/useProfileSheet.ts',
    table: 'resources/js/composables/hr/useTableSheet.ts',
    sheet: 'resources/js/composables/hr/useMtdScheduleSheet.ts',
};
const source = Object.fromEntries(
    Object.entries(files).map(([k, p]) => [
        k,
        k === 'payroll'
            ? `${read(p)}\n${read('resources/js/composables/hr/usePayrollPage.ts')}`
            : k === 'run'
              ? `${read(p)}\n${read('resources/js/composables/hr/usePayrollRunPage.ts')}`
              : sheetComposables[k]
                ? `${read(p)}\n${read(sheetComposables[k])}`
                : read(p),
    ]),
);
const template = (key) => parse(read(files[key])).descriptor.template.content;

test('the MTD schedule sheet, the profile sheet and the pages using them compile', () => {
    for (const [key, path] of Object.entries(files)) {
        assert.deepEqual(
            compileTemplate({ id: key, source: template(key), filename: path })
                .errors,
            [],
            path,
        );
    }
});

test('the MTD schedule sheet ships no tax number and posts every band and relief', () => {
    assert.match(source.sheet, /'\/hr\/payroll\/mtd-schedules'/);
    assert.match(source.sheet, /\.\.\.form\.reliefs/);
    // Every figure starts empty; only the first band's start is filled.
    assert.match(source.sheet, /rows: \[band\('0\.00'\)\]/);
    assert.doesNotMatch(source.sheet, /9,?000|4,?000|2,?000\.00/);
    assert.match(template('sheet'), /Tax on M, cat\. 1 &amp; 3 \(RM\)/);
    assert.match(template('sheet'), /Tax on M, cat\. 2 \(RM\)/);
    assert.match(template('sheet'), /Smallest MTD deducted \(RM\)/);
});

test('the Tables tab lists MTD schedules with check, reject and withdraw by someone else', () => {
    // Cards and one pop-up with Check, Reject and Withdraw (owner pick 2B, 28 Dec 2026).
    const tables = readFileSync(
        'resources/js/components/hr/payroll/TablesPolicy.vue',
        'utf8',
    );
    assert.match(tables, /title="PCB \(MTD\)"/);
    assert.match(tables, /emit\('decideMtd', item\.row, action\)/);
    assert.match(tables, /emit\('withdrawMtd', item\.row\)/);
    assert.match(template('payroll'), /askDecide\(mtdTarget\(m\), action\)/);
    assert.match(template('payroll'), /askWithdraw\(mtdTarget\(m\)\)/);
    assert.match(source.payroll, /'mtd-schedules'/);
    assert.match(tables, /Typed by hand on each run/);
});

test('the pay profile holds optional MTD details, and none keeps MTD typed each run', () => {
    assert.match(template('profile'), /data-test="profile-mtd-details"/);
    assert.match(template('profile'), /None: type MTD each run/);
    assert.match(template('profile'), /v-if="form\.mtdCategory === '2'"/);
    assert.match(source.profile, /mtd_category: worksOutMtd\.value/);
});

test('the run MTD box says a saved figure replaces the worked-out one', () => {
    assert.match(
        template('run'),
        /A\s+figure saved here replaces it for this run; leave it\s+empty to use the worked-out figure\./,
    );
    assert.doesNotMatch(template('run'), /does not work out MTD yet/);
});

test('the lines panel says which MTD figure counts, next to the figure', () => {
    assert.match(template('run'), /data-test="run-mtd-note"/);
    assert.match(
        source.run,
        /Worked out by KPJaya\. Check it against LHDN's published schedule before real use\./,
    );
    assert.match(source.run, /The typed figure counts for this run\./);
    // An employer-only scheme's zero employee line is not shown.
    assert.match(source.run, /startsWith\('HRD Corp levy employee'\)/);
});
