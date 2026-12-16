import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// UI-P1-1 (audit F-04): the QR form's under-18 phone label uses the phone-local date, the same one its own
// step check uses, never knownMinor's UTC default.
const form = readFileSync(
    new URL('../../resources/js/pages/PublicCheckIn/Show.vue', import.meta.url),
    'utf8',
);

test('the QR form passes the local date to every knownMinor call', () => {
    assert.match(
        form,
        /const todayText = computed\(\(\) =>\s+localToday\(new Date\(\)\)\.toISOString\(\)\.slice\(0, 10\),?\s+\);/,
    );
    assert.doesNotMatch(form, /knownMinor\(form\.date_of_birth\)/);
    assert.match(form, /knownMinor\(form\.date_of_birth, todayText\)/);
});
