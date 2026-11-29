import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');
const service = readFileSync(
    'app/Domain/DepartmentSpace/RoleHomeStore.php',
    'utf8',
);

test('the Store card shows only when the server sent it, with its two counts as links', () => {
    assert.match(page, /data-test="day-store-work"/);
    assert.match(page, /v-if="storeHome"/);
    assert.match(page, /Stock requests to prepare/);
    assert.match(page, /Purchase orders waiting for the\s+Director/);
    assert.match(page, /'storeHome'/);
});

test('the patients tile adds this month beside last week', () => {
    assert.match(page, /thisMonth/);
    assert.match(page, /Patients this month/);
});

test('the service reads counts under existing permissions and writes nothing', () => {
    assert.match(service, /inventory\.transfers\.dispatch\.branch/);
    assert.match(service, /inventory\.purchase_orders\.create\.organisation/);
    assert.doesNotMatch(service, /->update\(|->delete\(|::create\(/);
});
