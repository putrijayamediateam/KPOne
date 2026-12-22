import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Demo MyQueue port (owner, 1 Dec 2026: "design sama, perkataan ikut KPOne"): the doctor's own Consultation queue.
// Look only: every safety signal and action the old compact table carried must still be on the new board.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const board = read(
    'resources/js/components/patient-board/MyQueueBoardRows.vue',
);
const shared = read('resources/js/components/patient-board/PatientBoard.vue');
const page = read('resources/js/pages/Queue/Index.vue');
const flat = (source) => source.replace(/\s+/g, ' ');

// Clinic operation (owner, 19 Dec 2026): the doctor's queue and the branch board are one board that looks like the
// Registration board (its rows), scoped to the doctor's own patients for a doctor.
test('the shared board keeps its three layouts; the Consultation queue uses the Registration rows for every scope', () => {
    assert.match(shared, /<RegistrationBoardRows\s+v-if="layout === 'rows'"/);
    assert.match(shared, /<MyQueueBoardRows\s+v-else-if="compact"/);
    assert.match(shared, /<div v-else class="patient-board @container">/);
    assert.doesNotMatch(page, /<template v-if="live\.scope === 'own'">/);
    assert.match(page, /<PatientBoard[^>]*\slayout="rows"/);
});

test('the board shows No., Patient, Zone, Reason and Duration with an expand chevron per row', () => {
    for (const heading of ['No.', 'Patient', 'Zone', 'Reason', 'Duration']) {
        assert.match(
            board,
            new RegExp(
                `<th[^>]*>\\s*(?:<span[^>]*>)?\\s*${heading.replace('.', '\\.')}\\s*(?:</span>)?\\s*</th>`,
            ),
        );
    }

    assert.match(
        board,
        /:aria-expanded="\s*openRows\[row\.key\] \? 'true' : 'false'\s*"/,
    );
    assert.match(board, /'Hide details for' : 'Show details for'/);
    // The patient's second line: payment only; the KP number shows in the opened row (redesign round 2, owner 9 Dec 2026).
    assert.match(board, /data-testid="my-queue-patient-number"/);
    assert.match(flat(board), /--> \{\{ row\.coverageLabel \}\}/);
});

test('table rule: the reason folds under the patient on a narrow board, Actions stay pinned, phones get cards', () => {
    assert.match(board, /@max-\[1000px\]:hidden/);
    assert.match(board, /data-testid="my-queue-folded-reason"/);
    assert.match(board, /class="sticky right-0 z-10/);
    assert.match(board, /@media \(width < 640px\)/);
    assert.doesNotMatch(board, /overflow-x-auto/);
});

test('safety signals stay visible on the row, never only behind the chevron', () => {
    for (const text of [
        'Medicine ready for your check',
        'Not ready to call',
        'Overridden by doctor',
        'No triage yet',
        'Urgent',
        'Returned',
    ]) {
        assert.ok(board.includes(text), text);
    }

    assert.match(board, /data-testid="dispensary-check-waiting"/);
    assert.match(board, /data-testid="call-readiness-badge"/);
    assert.match(board, /data-testid="triage-zone-chip"/);
    assert.match(board, /<CallReadinessActions/);
    assert.match(board, /<TreatmentProgressBadge/);
    assert.match(board, /<TreatmentProgressActions/);
    // Q-1 waiting colours and the held dot.
    assert.match(board, /:data-waiting-tone="rowWaitingTone\(row\)"/);
    assert.match(board, /v-if="row\.statusTone === 'held'"/);
});

test('every row action is kept: Call In, Call again, treatment room, Details, WhatsApp, cancel and the override', () => {
    for (const text of [
        "label: 'Call In'",
        'Open Consultation',
        'Call again',
        'Call to treatment room',
        'Override flag and',
        'Cancel Visit',
        'Show details',
        'View triage',
        'Treatment progress…',
        '>Details</',
    ]) {
        assert.ok(flat(board).includes(text), text);
    }

    assert.match(board, /<WhatsAppLink/);
    assert.match(board, /:disabled="row\.callHold\?\.active"/);
    const cancel = board.match(
        /<DropdownMenuItem\s+v-if="row\.can\.cancel"([\s\S]*?)>Cancel Visit/,
    );
    assert.ok(cancel);
    assert.match(cancel[1], /variant="destructive"/);
});

test('the own-scope page keeps the filters, the sound switch, Call next, paging and the held notes', () => {
    // Clinic operation (owner, 19 Dec 2026): one page for both scopes, so the whole page is checked. The island
    // (With you now, Up next, Continue consultation) and the helpful info column are gone by the owner's decision.
    const own = page;

    // Page review 17 (owner, 7 Dec 2026, layout C): sliding status pills carry the counts (no count tiles), and the
    // urgency pills apply at once.
    assert.ok(
        !own.includes('<MyQueueMetrics'),
        'no count tiles on the own queue',
    );

    for (const text of [
        // Rebuild page 8 (owner, 22 Dec 2026): the prototype's status pills; no "Live" line and no Reset button.
        'role="tablist"',
        '@click="chooseUrgency(option.value)"',
        'Notification sound:',
        'My room today',
        '<CallNextControl',
        'data-testid="held-call-next-note"',
        'data-testid="held-resume-note"',
        'Previous carry-over',
        '<RedZoneAlertBanner',
    ]) {
        assert.ok(own.includes(text), text);
    }

    for (const gone of ['With you now', 'Up next', '<HelpfulInfoPanel']) {
        assert.ok(!own.includes(gone), gone);
    }
});
