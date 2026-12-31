import assert from 'node:assert/strict';
import test from 'node:test';
import { personState } from '../../resources/js/lib/payroll-people.ts';

// Check people on a payroll run (owner pick B, 29 Dec 2026): who needs a look, and why.
const person = (more = {}) => ({
    errors: [],
    warnings: [],
    profileWaiting: false,
    bankWaiting: false,
    bankMissing: false,
    compare: { differenceSen: 0, isNew: false, why: '' },
    ...more,
});

test('someone paid the same with only missing bank details needs no look', () => {
    assert.deepEqual(
        personState(
            person({
                bankMissing: true,
                warnings: ['No confirmed bank details'],
            }),
        ),
        { look: false, changed: false, chip: null, tone: null, why: '' },
    );
});

test('an error leads, then pay and bank to confirm, then other warnings, then what changed', () => {
    const changed = {
        compare: { differenceSen: 13100, isNew: false, why: 'Basic pay up' },
    };
    const tone = (more) => personState(person({ ...changed, ...more }));

    assert.equal(tone({ errors: ['MTD not entered'] }).tone, 'red');
    assert.equal(tone({ profileWaiting: true }).chip, 'Confirm pay');
    assert.equal(tone({ bankWaiting: true }).chip, 'Confirm bank');
    assert.equal(
        tone({ warnings: ['A clock-in has no clock-out'] }).chip,
        'Check',
    );
    assert.deepEqual(tone({}), {
        look: true,
        changed: true,
        chip: null,
        tone: 'money',
        why: 'Basic pay up',
    });
});

test('a part that changed counts even when net pay is the same, and a first payroll is new', () => {
    assert.equal(
        personState(
            person({
                compare: { differenceSen: 0, isNew: false, why: 'No overtime' },
            }),
        ).look,
        true,
    );
    assert.equal(
        personState(
            person({
                compare: { differenceSen: 5, isNew: true, why: 'First' },
            }),
        ).chip,
        'New',
    );
    assert.equal(personState(person({ compare: null })).look, false);
});
