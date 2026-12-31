import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) => readFileSync(p, 'utf8');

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
