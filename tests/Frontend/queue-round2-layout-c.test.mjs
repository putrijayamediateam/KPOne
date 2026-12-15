import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Redesign round 2 (owner, 9 Dec 2026, layout C): the branch Consultation queue takes the Registration board's frame.
const page = readFileSync(
    new URL('../../resources/js/pages/Queue/Index.vue', import.meta.url),
    'utf8',
);
const branch = page.slice(page.indexOf('<template v-else>'));

test('the branch queue has one soft filter card: status pills, search and urgency pills, no count tiles or Apply', () => {
    assert.match(branch, /data-testid="queue-filter-card"/);
    assert.match(branch, /<OperationalTabs[\s\S]{0,200}variant="segmented"/);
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
    assert.equal(
        [
            ...page.matchAll(
                /id="queue-board-card"\s*class="[^"]*xl:min-h-\[calc\(100dvh-/g,
            ),
        ].length,
        2,
    );
});

test("the doctor's queue shows who is with them and Call next in one dark island that widens, above a full-width queue", () => {
    const own = page.slice(
        page.indexOf('<template v-if="live.scope === \'own\'">'),
        page.indexOf('<template v-else>'),
    );
    const island = own.indexOf('data-testid="queue-island"');
    assert.ok(island > 0 && island < own.indexOf('id="queue-board-card"'));
    assert.match(own, /bg-\[#1c1c1e\][^"]*dark:bg-\[#2c2c2e\]/);
    assert.match(
        own,
        /withYouNow\.length\s*\? 'max-w-\[820px\] sm:py-2'\s*: 'max-w-\[640px\]'/,
    );
    assert.match(
        page,
        /const showHelpfulInfo = ref\(props\.snapshot\.scope !== 'own'\);/,
    );
    assert.doesNotMatch(own, /minmax\(300px,0\.8fr\)/);
});

test("the doctor's island sits at the right end of its row on wide screens, after the room and the sound", () => {
    assert.match(page, /xl:order-2 xl:flex-1 xl:justify-end/);
    assert.match(
        page,
        /justify-center gap-2 xl:order-1"\s*data-testid="my-queue-tools"/,
    );
});
