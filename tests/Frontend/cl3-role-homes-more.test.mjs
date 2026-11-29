import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');
const read = (p) => readFileSync(p, 'utf8');

test('the HR, clinic totals and supplier bills cards show only when the server sent them', () => {
    assert.match(page, /data-test="day-hr-week"/);
    assert.match(page, /v-if="hrHome"/);
    assert.match(page, /data-test="day-clinic-totals"/);
    assert.match(page, /totalsHome && !financeHome/);
    assert.match(page, /data-test="day-supplier-bills"/);
    assert.match(page, /v-if="billsHome"/);

    for (const key of ['hrHome', 'totalsHome', 'billsHome']) {
        assert.match(page, new RegExp(`'${key}'`));
    }
});

test('each service stands behind existing permissions and writes nothing', () => {
    const totals = read('app/Domain/DepartmentSpace/RoleHomeTotals.php');
    const bills = read('app/Domain/DepartmentSpace/RoleHomeSupplierBills.php');
    const hr = read('app/Domain/DepartmentSpace/RoleHomeHr.php');
    assert.match(totals, /reports\.sales\.export\.organisation/);
    assert.match(bills, /SupplierInvoiceService::RECORD/);
    assert.match(hr, /rosterWeek|credentialsDue|away/);

    for (const source of [totals, bills, hr]) {
        assert.doesNotMatch(
            source,
            /->update\(|->delete\(|::create\(|->insert/,
        );
    }
});
