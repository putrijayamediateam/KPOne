import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Redesign round 2 (owner, 9 Dec 2026, layout C): the branch Consultation queue takes the Registration board's frame.
const page = readFileSync(
    new URL('../../resources/js/pages/Queue/Index.vue', import.meta.url),
    'utf8',
);
// Clinic operation build (owner, 19-20 Dec 2026): one layout for both scopes.
const branch = page;

test('the branch queue has one soft filter card: status pills, search and urgency pills, no count tiles or Apply', () => {
    assert.match(branch, /data-testid="queue-filter-card"/);
    // Rebuild page 8 (owner, 22 Dec 2026): the Registration board's status pills.
    assert.match(
        branch,
        /role="tablist"\s*aria-label="Consultation Queue status"/,
    );
    assert.match(branch, /@click="chooseUrgency\(option\.value\)"/);
    assert.doesNotMatch(
        page,
        /<MyQueueMetrics|isApplyingFilters \? 'Applying…' : 'Apply'/,
    );
    assert.match(branch, /Notification sound:/);
});

test('the queue rows keep the patient number for the opened row only', () => {
    const rows = readFileSync(
        new URL(
            '../../resources/js/components/patient-board/MyQueueBoardRows.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.equal([...rows.matchAll(/\{\{ row\.patientNumber \}\}/g)].length, 1);
    assert.match(rows, /Patient No\.[\s\S]{0,400}\{\{ row\.patientNumber \}\}/);
});

test('the urgency pills keep one weight so the pill slides without the next option jumping, and both boards fill the screen', () => {
    assert.doesNotMatch(
        page,
        /aria-pressed:font-semibold aria-pressed:text-foreground lg:min-h-7/,
    );
    // One board card for both scopes, as on the Registration board.
    assert.equal([...page.matchAll(/id="queue-board-card"/g)].length, 1);
});

test("the doctor's queue has no dark island and no right column (clinic operation build, 20 Dec 2026)", () => {
    assert.doesNotMatch(page, /data-testid="queue-island"|bg-\[#1c1c1e\]/);
    assert.doesNotMatch(page, /<aside/);
    assert.doesNotMatch(page, /RoomsTodayCard/);
});
