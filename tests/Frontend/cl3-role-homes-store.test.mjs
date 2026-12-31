import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const service = readFileSync(
    'app/Domain/DepartmentSpace/RoleHomeStore.php',
    'utf8',
);

test('the service reads counts under existing permissions and writes nothing', () => {
    assert.match(service, /inventory\.transfers\.dispatch\.branch/);
    assert.match(service, /inventory\.purchase_orders\.create\.organisation/);
    assert.doesNotMatch(service, /->update\(|->delete\(|::create\(/);
});
