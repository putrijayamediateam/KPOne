import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/HR/LocumPay.vue', 'utf8');

test('the statements tab shows the month summary and marks the open locum', () => {
    assert.match(page, /data-test="locum-summary"/);
    assert.match(page, /Still to pay \(so far\)/);
    assert.match(page, /Rate missing/);
    assert.match(page, /locumPay\.statement\?\.workerId === row\.id/);
});

test('the page uses the standard frame', () => {
    assert.match(
        page,
        /class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4[^"]*"\s+data-test="hr-locum-pay"/,
    );
});
