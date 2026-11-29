import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');
const service = readFileSync(
    'app/Domain/DepartmentSpace/RoleHomeFinance.php',
    'utf8',
);

test('the Finance home shows money, the clinic target bar and go-to links only when financeHome is present', () => {
    assert.match(page, /data-test="day-finance-money"/);
    assert.match(page, /data-test="day-finance-target"/);
    assert.match(page, /data-test="day-finance-go"/);
    assert.match(page, /v-if="financeHome"/);
    assert.match(page, /role="progressbar"/);
});

test('the Finance home refreshes live', () => {
    assert.match(page, /'financeHome'/);
});

test('the service stands behind the overview permission and reads no new data', () => {
    assert.match(service, /DirectorOverviewService::PERMISSION/);
    assert.doesNotMatch(service, /DB::|::create\(|->update\(/);
});
