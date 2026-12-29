import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

// HR-7c payslips and exports (HR-PLAN section 17; approved by B.E.R.N.I.S.S for the owner, 2026-11-07).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const files = {
    payslip: 'resources/js/pages/HR/Payslip.vue',
    exports: 'resources/js/components/hr/payroll/ExportsTab.vue',
    records: 'resources/js/pages/HR/Records.vue',
    payroll: 'resources/js/pages/HR/Payroll.vue',
};
// The page's script lives in its shared composable (V2 Payroll); the template is still read from the page.
const source = Object.fromEntries(
    Object.entries(files).map(([k, p]) => [
        k,
        k === 'payroll'
            ? `${read(p)}\n${read('resources/js/composables/hr/usePayrollPage.ts')}`
            : k === 'exports'
              ? `${read(p)}\n${read('resources/js/composables/hr/useExportsTab.ts')}`
              : read(p),
    ]),
);
const template = (key) => parse(read(files[key])).descriptor.template.content;

test('the payslip page, the Exports tab and the pages using them compile', () => {
    for (const [key, path] of Object.entries(files)) {
        assert.deepEqual(
            compileTemplate({ id: key, source: template(key), filename: path })
                .errors,
            [],
            path,
        );
    }
});

test('the payslip prints on A4, white in every theme, with no app layout', () => {
    assert.match(source.payslip, /@page \{\s*size: A4;\s*margin: 15mm;/);
    assert.match(template('payslip'), /class="document-print payslip/);
    assert.match(template('payslip'), /print:bg-white print:text-black/);
    assert.match(template('payslip'), /print:hidden/);
    assert.match(read('resources/js/app.ts'), /case name === 'HR\/Payslip':/);
});

test('the payslip shows net pay in bold, the bank masked, employer parts as information and the accountant line', () => {
    assert.match(template('payslip'), /text-xl font-bold tabular-nums/);
    assert.match(
        template('payslip'),
        /ending\s+\{\{ payslip\.bank\.last4 \}\}/,
    );
    // Only the last four reach the payslip; no full account number field exists on it.
    assert.doesNotMatch(
        source.payslip,
        /bank\.account\b|accountNumber|account_number/,
    );
    assert.match(template('payslip'), /Employer contributions \(information\)/);
    assert.match(
        template('payslip'),
        /Generated\s+by\s+KPJaya\.\s+Statutory\s+figures\s+come\s+from\s+the\s+tables\s+the\s+clinic\s+entered\s+and\s+checked\s+in\s+KPJaya\.\s+Check\s+them\s+against\s+current\s+law\s+\(official\s+KWSP\/EPF,\s+PERKESO\/SOCSO,\s+HRD\s+Corp\s+and\s+LHDN\s+schedules\)\s+before\s+real\s+use\.\s+Synthetic\s+data\s+only\./,
    );
    assert.match(source.payslip, /import \{ myr \} from '@\/types\/billing';/);
    assert.doesNotMatch(source.payslip, /toFixed\(|\/ 100\b|parseFloat\(/);
});

test('the payslip letterhead is the clinic name in bold, then the address and the printed phone line', () => {
    const head = template('payslip')
        .split('data-test="payslip-letterhead"')[1]
        .split('</header>')[0];
    assert.match(
        head,
        /font-bold">\s*\{\{ payslip\.letterhead\.clinicName \}\}/,
    );
    assert.ok(
        head.indexOf('clinicName') < head.indexOf('letterhead.address') &&
            head.indexOf('letterhead.address') <
                head.indexOf('letterhead.contact'),
    );
    assert.doesNotMatch(head, /legalName|registration|<img/);
});

test('My HR details lists your own payslips with no amount and links to each', () => {
    assert.match(template('records'), /My payslips/);
    assert.match(template('records'), /:href="`\/hr\/payslips\/\$\{p\.id\}`"/);
    assert.match(template('records'), /No payslips yet\./);
    const section = template('records').split('data-test="my-payslips"')[1];
    assert.doesNotMatch(section.split('</section>')[0], /myr\(|Sen\b/);
});

test('exports download through a recorded POST, never a stored file, and the bank file waits for bank details', () => {
    assert.match(source.exports, /method: 'POST'/);
    assert.match(source.exports, /'X-CSRF-TOKEN'/);
    assert.match(
        source.exports,
        /\/hr\/payroll\/runs\/\$\{run\.id\}\/export\/\$\{kind\}/,
    );
    assert.match(
        template('exports'),
        /:disabled="\s*!!busy \|\| run\.missingBank\.length === run\.people\s*"/,
    );
    assert.match(template('exports'), /pay\s+them\s+outside\s+the\s+file/);
    assert.match(template('exports'), /keep\s+their\s+leading\s+zeros/);
    assert.match(template('exports'), /Statutory summary for the portals/);
    assert.match(template('exports'), /KPJaya files nothing\./);
    assert.match(template('payroll'), /<ExportsTab/);
    // A locked run's own page has its files; the names of the tabs are in HrHubTabs (owner, 28 Dec 2026).
    assert.match(
        read('resources/js/components/hr/payroll/MonthSteps.vue'),
        /id="files"[\s\S]*?<ExportsTab :runs="\[run\.files\]" single \/>/,
    );
});

test('nothing in HR-7c sends a message', () => {
    for (const key of ['payslip', 'exports']) {
        assert.doesNotMatch(source[key], /whatsapp|mailto:|sms:/i, files[key]);
    }
});
