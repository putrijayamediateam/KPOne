// The Credentials list (owner, 28 Dec 2026, HR prototype Idea 24): what each line says and the order they come in.
import assert from 'node:assert/strict';
import test from 'node:test';
import {
    credentialLines,
    daysLeftWords,
    endTone,
    sortLines,
} from '../../resources/js/components/hr/credentials/list.ts';

const TODAY = '2026-12-29';
const types = [
    { typeId: 'apc', name: 'APC' },
    { typeId: 'bls', name: 'BLS' },
];
const cell = (code, expiresOn = null, waiting = false) => ({
    status: { code, words: '' },
    waiting,
    expiresOn,
});
const rows = [
    {
        id: 'b',
        name: 'Bee',
        contractEndsOn: '2027-01-31',
        cells: {
            apc: cell('valid', '2028-01-01'),
            bls: cell('expired', '2026-12-01', true),
        },
    },
    {
        id: 'a',
        name: 'Ann',
        contractEndsOn: '2027-06-30',
        cells: { apc: cell('not_recorded'), bls: cell('expiring', TODAY) },
    },
    {
        id: 'c',
        name: 'Cee',
        contractEndsOn: null,
        cells: { apc: null, bls: cell('no_expiry') },
    },
];
const say = (l) => `${l.row.name} ${l.what} ${l.status.text}`;

test('missing first, then the soonest to end, and no end date last', () => {
    const lines = credentialLines(rows, types, TODAY);
    assert.deepEqual(sortLines(lines, 'soonest').map(say), [
        'Ann APC Missing',
        'Bee BLS Pending review',
        'Ann BLS Expiring soon',
        'Bee Contract Expiring soon',
        'Ann Contract Valid',
        'Bee APC Valid',
        'Cee BLS Valid',
    ]);
    assert.deepEqual(
        sortLines(lines, 'name').map((l) => l.row.name),
        ['Ann', 'Ann', 'Ann', 'Bee', 'Bee', 'Bee', 'Cee'],
    );
});

test('an expired one that waits for a check counts in both, and keeps its red date', () => {
    const [line] = credentialLines(rows, types, TODAY, 'bls');
    assert.deepEqual(line.groups, ['expired', 'waiting']);
    assert.equal(endTone(line), 'red');
    assert.equal(line.daysLeft, -28);
});

test('one credential chosen leaves the contracts out', () => {
    assert.ok(
        credentialLines(rows, types, TODAY, 'apc').every(
            (l) => l.typeId === 'apc',
        ),
    );
});

test('days left in words', () => {
    assert.deepEqual([-28, -1, 0, 1, 33].map(daysLeftWords), [
        'Expired 28 days ago',
        'Expired 1 day ago',
        'Expires today',
        '1 day',
        '33 days',
    ]);
});
