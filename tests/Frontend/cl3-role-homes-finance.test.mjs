import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const service = readFileSync(
    'app/Domain/DepartmentSpace/RoleHomeFinance.php',
    'utf8',
);

test('the service stands behind the overview permission and reads no new data', () => {
    assert.match(service, /DirectorOverviewService::PERMISSION/);
    assert.doesNotMatch(service, /DB::|::create\(|->update\(/);
});
