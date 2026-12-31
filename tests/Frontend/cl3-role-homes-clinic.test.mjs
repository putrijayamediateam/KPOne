import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const service = readFileSync(
    'app/Domain/DepartmentSpace/RoleHomeClinic.php',
    'utf8',
);

test('the service decides scope itself, reads counts only and never writes', () => {
    assert.match(service, /DirectorOverviewService::PERMISSION/);
    assert.match(service, /queue\.view\.branch/);
    assert.doesNotMatch(service, /DB::|::create\(|->update\(|->delete\(/);
});
