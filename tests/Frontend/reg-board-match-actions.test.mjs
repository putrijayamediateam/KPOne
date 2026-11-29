import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Registration board = demo: a waiting consultation reads "Call in to Room N" when the assigned doctor has a room today;
// otherwise the action stays "Call In". The server sends callRoom (read-only, per doctor, the room Call In resolves).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const board = read('resources/js/components/patient-board/PatientBoard.vue');
const index = read('resources/js/pages/Registration/Index.vue');
const types = read('resources/js/types/patientBoard.ts');
const visit = read('resources/js/types/visit.ts');

test('the main action names the room and falls back to Call In', () => {
    assert.match(
        board,
        /label: row\.callRoom \? `Call in to \$\{row\.callRoom\}` : 'Call In',/,
    );
});

test('callRoom flows from the visit row to the board row and is optional', () => {
    assert.match(index, /callRoom: visit\.callRoom \?\? null,/);
    assert.match(types, /callRoom\?: string \| null;/);
    assert.match(visit, /callRoom\?: string \| null;/);
});

test('the status word is plain text with a Long wait flag beside Urgent', () => {
    assert.match(board, /data-testid="long-wait-flag"/);
    assert.match(board, /rowWaitingTone\(row\) !== 'normal'/);
});
