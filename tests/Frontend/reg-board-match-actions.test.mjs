import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Registration board = demo (the rows layout, RegistrationBoardRows.vue): a waiting consultation reads "Call in to Room N"
// when the assigned doctor has a room today; otherwise "Call in". The server sends callRoom (read-only, batched per page,
// the room Call In resolves). The Queue board's table (PatientBoard.vue) is not changed by this work.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const rows = read(
    'resources/js/components/patient-board/RegistrationBoardRows.vue',
);
const table = read('resources/js/components/patient-board/PatientBoard.vue');
const index = read('resources/js/pages/Registration/Index.vue');
const types = read('resources/js/types/patientBoard.ts');
const visit = read('resources/js/types/visit.ts');

test('the main action names the room and falls back to Call in', () => {
    assert.match(
        rows,
        /label: row\.callRoom \? `Call in to \$\{row\.callRoom\}` : 'Call in',/,
    );
});

test('a visit with nothing else to do has no main button, only Close (prototype)', () => {
    // Rebuild page 3 (owner, 22 Dec 2026): was "Open visit"; Visit details stays an icon.
    assert.match(
        rows,
        /no next step for this person leaves only Close[\s\S]*?return null;\n\};/,
    );
    assert.doesNotMatch(rows, /'View visit'/);
});

test('callRoom flows from the visit row to the board row and is optional', () => {
    assert.match(index, /callRoom: visit\.callRoom \?\? null,/);
    assert.match(types, /callRoom\?: string \| null;/);
    assert.match(visit, /callRoom\?: string \| null;/);
});

test('the status is a coloured chip in the prototype colours; the flags beside it keep their colour', () => {
    // Rebuild page 1 (owner, 21 Dec 2026): the prototype's chip colours (Waiting blue, Serving Now green, …).
    // Rebuild page 3: the colour list moved to boardChips.ts, shared with the visit pop-up's status chip.
    const chips = read('resources/js/components/patient-board/boardChips.ts');
    assert.match(chips, /Waiting:\s*'bg-\[#e8f0fe\] text-\[#1a4fa0\]/);
    assert.match(chips, /'On Hold':\s*'bg-\[#fff4dc\] text-\[#7a4f00\]/);
    assert.match(rows, /:class="statusChip\(row\)"/);
    assert.match(rows, />Urgent</);
    assert.match(rows, />Not ready</);
});

test('the Queue board table is untouched by this work', () => {
    assert.doesNotMatch(
        table,
        /callRoom|doctorDisplayName|data-testid="long-wait-flag"/,
    );
    assert.match(table, /label: 'Call In',/);
});

test('the time reads "N min here" and the status word is as the prototype writes it', () => {
    // Rebuild page 1 (owner, 21 Dec 2026): prototype "N min here"; past an hour "1 hr 5 min".
    assert.match(rows, /`\$\{minutes\} min here`/);
    assert.ok(rows.includes('>{{ stepTime(row) }}</span'));
    assert.ok(rows.includes('>{{ row.statusLabel }}</span'));
    // The row keeps the coverage chip (the note is its tooltip) and the visit pop-up shows the whole Panel note.
    assert.match(rows, /:title="row\.panelNote \?\? row\.coverageLabel"/);
    assert.match(
        read('resources/js/components/patient-board/VisitRowDialog.vue'),
        // Rebuild page 3: the Panel note sits in the prototype's Coverage tile, after the member reference.
        /row\.details\?\.memberReference,\s*row\.panelNote/,
    );
});
