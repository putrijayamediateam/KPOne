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

test('Daniel on #1493: Panel totals once, one Go to card, "of target" and "No target set", the branch named on the money card', () => {
    assert.match(page, /v-for="r in financeHome\s*\? \[\]/);
    assert.match(page, /v-if="shortcuts\.length && !financeHome"/);
    assert.match(page, /financeGo/);
    assert.match(page, /% of target/);
    assert.match(page, /No target set/);
    assert.match(page, /branchToday\?\.branchName/);
});
