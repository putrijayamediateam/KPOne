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

test('a visit with nothing else to do reads Open visit', () => {
    assert.match(
        rows,
        /kind: 'link',\s+label: 'Open visit',\s+href: visitHref\(row\.visitNumber\),/,
    );
    assert.doesNotMatch(rows, /'View visit'/);
});

test('callRoom flows from the visit row to the board row and is optional', () => {
    assert.match(index, /callRoom: visit\.callRoom \?\? null,/);
    assert.match(types, /callRoom\?: string \| null;/);
    assert.match(visit, /callRoom\?: string \| null;/);
});

test('the status is a plain word; the flags beside it keep their colour', () => {
    assert.match(rows, /waiting: 'text-foreground'/);
    assert.match(rows, /held: 'text-warning-strong'/);
    // Clinic operation (owner, 19 Dec 2026): the status is a soft grey pill in the prototype's Status column.
    assert.match(
        rows,
        /class="inline-flex rounded-full bg-muted px-2 py-0\.5 text-xs font-semibold"\s*:class="statusClass\(row\.statusTone\)"/,
    );
    assert.match(rows, />Urgent</);
    assert.match(rows, />Not ready to call</);
});

test('the Queue board table is untouched by this work', () => {
    assert.doesNotMatch(
        table,
        /callRoom|doctorDisplayName|data-testid="long-wait-flag"/,
    );
    assert.match(table, /label: 'Call In',/);
});

test('the wait chip does not repeat Waiting, the row word is sentence case and the Panel note wraps (Daniel, 29 Nov)', () => {
    const flat = rows.replace(/\s+/g, ' ');
    assert.ok(
        flat.includes(
            "row.statusLabel === 'Waiting' ? row.durationLabel.replace(/^Waiting\\s+/, '')",
        ),
    );
    // Clinic operation (owner, 19 Dec 2026): the time sits in the Duration column, through stepTime (Done hh:mm once complete).
    assert.ok(flat.includes(': durationChip(row);'));
    assert.ok(flat.includes('>{{ stepTime(row)'));
    assert.ok(
        flat.includes("row.statusLabel === 'Serving Now' ? 'Serving now'"),
    );
    assert.ok(flat.includes('>{{ statusWord(row) }}</span'));
    // Clinic operation (owner, 19 Dec 2026): the row keeps the coverage chip (the note is its tooltip) and the
    // visit pop-up shows the whole Panel note.
    assert.match(rows, /:title="row\.panelNote \?\? row\.coverageLabel"/);
    assert.match(
        read('resources/js/components/patient-board/VisitRowDialog.vue'),
        /v-if="row\.panelNote"/,
    );
});
