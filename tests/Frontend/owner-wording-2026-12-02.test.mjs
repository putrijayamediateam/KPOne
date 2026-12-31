import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Owner wording decisions, 2 Dec 2026.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8').replace(
        /\s+/g,
        ' ',
    );

test('clock-in photos: kept for 7 years, no longer "to confirm"', () => {
    const attendance = read('resources/js/pages/HR/Attendance.vue');
    const notice = read(
        'resources/js/components/hr/attendance/ClockPhotoNotice.vue',
    );

    assert.match(attendance, /HR can see it\. Kept for 7 years\./);
    assert.doesNotMatch(attendance, /7 years \(to confirm\)/);
    assert.doesNotMatch(notice, /to confirm in the PDPA review/);
});

test('job applications: the softer closing sentence', () => {
    const page = read('resources/js/pages/HR/Applications.vue');

    assert.match(
        page,
        /KPJaya closes this application on \{\{ viewing\.autoRejectOn \}\} and lets the candidate know it was not successful\./,
    );
    assert.doesNotMatch(page, /closes this as Auto-rejected on/);
});

test('stock search: an empty result says what to try', () => {
    const select = read(
        'resources/js/components/inventory/InventorySearchSelect.vue',
    );

    assert.match(select, /No matches\. Try another name or code\./);
});

test('payslip and payroll run show the Net pay line from the server totals, in the server order', () => {
    const line = read('resources/js/components/hr/payroll/NetPayLine.vue');

    assert.match(
        line,
        /Net pay = Earnings \{\{ myr\(totals\.earnings\) \}\} − Deductions \{\{ myr\(totals\.deduction\) \}\} − Employee contributions \{\{ myr\(totals\.employee\) \}\} − MTD \(PCB\) \{\{ myr\(totals\.mtd\) \}\} \+ Refunds \{\{ myr\(totals\.refund\) \}\} =/,
    );
    assert.match(line, /myr\(totals\.net\)/);
    assert.match(
        read('resources/js/pages/HR/Payslip.vue'),
        /<NetPayLine :totals="payslip\.totals" \/>/,
    );
    assert.match(
        read('resources/js/components/hr/payroll/CheckPay.vue'),
        /<NetPayLine :totals="current\.totals" \/>/,
    );
    // The server works the net out in the same order.
    assert.match(
        read('app/Domain/HR/Payroll/Services/PayrollRunCalculator.php'),
        /\$totals\['net'\] = \$totals\['earnings'\] - \$totals\['deduction'\] - \$totals\['employee'\] - \$totals\['mtd'\] \+ \$totals\['refund'\];/,
    );
});
