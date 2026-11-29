import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Registration board = demo: a row opens to its details. The server sends a read-only `details` block (masked phone, the
// Panel's member reference, a timeline in branch time); the page only draws it. Allergies are deliberately not shown.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const board = read('resources/js/components/patient-board/PatientBoard.vue');
const index = read('resources/js/pages/Registration/Index.vue');
const flat = board.replace(/\s+/g, ' ');

test('each row has a labelled chevron button that controls its details', () => {
    assert.match(board, /data-testid="board-expand"/);
    assert.match(board, /:aria-expanded="isExpanded\(row\)"/);
    assert.match(board, /:aria-controls="`details-\$\{row\.key\}`"/);
    assert.ok(flat.includes("isExpanded(row) ? 'Hide' : 'Show'"));
});

test('rows are one tbody each, so the table markup of every row stays as it was', () => {
    assert.match(
        board,
        /<tbody\s+v-for="row in rows"\s+:key="row\.key"\s+class="border-b border-border\/60 last:border-0"\s*>/,
    );
    assert.match(board, /<tbody v-if="!rows\.length">/);
});

test('the details show the demo facts and nothing clinical beyond the existing triage gate', () => {
    for (const label of [
        'Who pays',
        'Doctor and room',
        'Reason',
        'Phone',
        'Today',
        'Visit details',
        'Edit visit',
    ]) {
        assert.ok(flat.includes(label), label);
    }

    // Triage appears only inside the existing triage gate; allergies are not on this screen.
    assert.ok(flat.includes('<template v-if="row.triage?.triaged">'));
    assert.doesNotMatch(board, /[Aa]llerg/);
    // The phone comes masked from the server; the page never builds it from a number.
    assert.match(board, /row\.details\?\.phone \?\? 'Not recorded'/);
});

test('details travel from the visit row to the board row', () => {
    assert.match(index, /details: visit\.details \?\? null,/);
});
