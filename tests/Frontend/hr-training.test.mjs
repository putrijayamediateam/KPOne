// Training records (owner, 28 Dec 2026, HR prototype idea 18): the status of a course follows its date and its marks.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import {
    peopleWords,
    trainingStatus,
} from '../../resources/js/components/hr/training/training.ts';

const course = (heldOn, ...statuses) => ({
    cancelled: false,
    heldOn,
    participants: statuses.map((status) => ({ status })),
});

test('a training is planned, then pending until everyone is marked, then completed', () => {
    const today = '2026-12-29';
    assert.equal(
        trainingStatus(course('2026-12-30', 'registered'), today),
        'planned',
    );
    assert.equal(
        trainingStatus(course(today, 'registered', 'attended'), today),
        'pending',
    );
    const done = course('2026-12-01', 'attended', 'absent');
    assert.equal(trainingStatus(done, today), 'completed');
    assert.equal(peopleWords(done, 'completed'), '1 of 2 attended');
    assert.equal(
        trainingStatus({ ...done, cancelled: true }, today),
        'cancelled',
    );
});

test('Training is a pill of Employee Management and of My HR details', () => {
    const hub = readFileSync(
        'resources/js/components/hr/HrHubTabs.vue',
        'utf8',
    );
    assert.match(hub, /key: 'training',\s+label: 'Training',/);
    assert.match(hub, /'clinician-credentials',\s+'training',/);
});
