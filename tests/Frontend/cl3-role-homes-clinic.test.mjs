import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');
const service = readFileSync(
    'app/Domain/DepartmentSpace/RoleHomeClinic.php',
    'utf8',
);

test('the clinic card shows only when the server sent it and names the scope', () => {
    assert.match(page, /data-test="day-clinic-now"/);
    assert.match(page, /clinicHome &&/);
    assert.match(page, /Clinic overview, all branches/);
    assert.match(page, /clinicHome\.scope === 'all'/);
});

test('the clinic card refreshes live', () => {
    assert.match(page, /'clinicHome'/);
});

test('the service decides scope itself, reads counts only and never writes', () => {
    assert.match(service, /DirectorOverviewService::PERMISSION/);
    assert.match(service, /queue\.view\.branch/);
    assert.doesNotMatch(service, /DB::|::create\(|->update\(|->delete\(/);
});
