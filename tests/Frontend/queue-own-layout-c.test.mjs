import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 17 (owner, 7 Dec 2026, layout C): the doctor's own Consultation queue in two panes.
const page = readFileSync(
    new URL('../../resources/js/pages/Queue/Index.vue', import.meta.url),
    'utf8',
);
const own = page.slice(
    page.indexOf('<template v-if="live.scope === \'own\'">'),
    page.indexOf('<template v-else>'),
);

test('the island shows who is with the doctor now and who Call next will call', () => {
    assert.match(
        page,
        /const withYouNow = computed\(\(\) =>\s*live\.value\.serving\.filter\(\(row\) => !row\.isHeld\)\.map\(toBoardRow\),?\s*\);/,
    );
    assert.match(
        page,
        /const upNext = computed\(\(\) => live\.value\.callNext\?\.candidate \?\? null\);/,
    );
    const withYou = own.indexOf('data-testid="queue-with-you-now"');
    const upNext = own.indexOf('data-testid="queue-up-next"');
    const board = own.indexOf('id="queue-board-card"');
    assert.ok(withYou > 0 && withYou < upNext && upNext < board);
    assert.match(
        own,
        /v-if="row\.can\.openConsultation"[\s\S]*?@click="openConsultation\(row\)"[\s\S]*?Continue consultation/,
    );
    assert.ok(
        own.indexOf('<CallNextControl') > upNext &&
            own.indexOf('<CallNextControl') < board,
    );
});

test('the helpful info keeps its Show/Hide switch, on the right on wide screens and after the queue on phones', () => {
    // Redesign round 2 (owner, 9 Dec 2026, Dynamic Island): the left pane is gone; the helpful info opens as a slim
    // right column beside the full-width queue.
    assert.match(
        own,
        /<Transition name="helpful-panel">\s*<HelpfulInfoPanel\s*v-if="showHelpfulInfo"\s*class="flex min-w-0"/,
    );
    assert.match(own, /@click="showHelpfulInfo = !showHelpfulInfo"/);
    assert.ok(
        own.indexOf('<HelpfulInfoPanel') > own.indexOf('id="queue-board-card"'),
    );
    assert.match(
        own,
        /showHelpfulInfo\s*\? 'xl:grid-cols-\[minmax\(0,1fr\)_300px\]/,
    );
});

test('the urgency pills slide and apply at once; the counts show once, on the status pills', () => {
    assert.match(
        own,
        /role="group"\s*aria-label="Urgency"[^>]*>\s*<SlidingPill \/>/,
    );
    assert.match(
        page,
        /const chooseUrgency = \(value: string\) => \{[\s\S]*?void applyFilters\(\);/,
    );
    assert.doesNotMatch(own, /<MyQueueMetrics/);
    assert.match(own, /<OperationalTabs[\s\S]*?variant="segmented"/);
});

test('an opened row is soft grey in every cell, on the queue and on Registration', () => {
    for (const path of [
        'resources/js/components/patient-board/MyQueueBoardRows.vue',
        'resources/js/components/patient-board/RegistrationBoardRows.vue',
    ]) {
        const rows = readFileSync(
            new URL(`../../${path}`, import.meta.url),
            'utf8',
        );
        assert.doesNotMatch(
            rows,
            /openRows\[row\.key\][^\n]*bg-info-wash/,
            path,
        );
        assert.match(
            rows,
            /openRows\[row\.key\]\s*\?\s*'bg-muted'\s*:\s*'hover:bg-muted\/20'/,
            path,
        );
        assert.match(
            rows,
            /board-details-row border-b border-border\/60 bg-muted"/,
            path,
        );
    }
});

test('the Patients page shows Today and Online Check-in Requests only to people who may open them', () => {
    const patients = readFileSync(
        new URL('../../resources/js/pages/Patient/Index.vue', import.meta.url),
        'utf8',
    );
    assert.match(
        patients,
        /label: 'Online Check-in Requests',[\s\S]*?show: permissions\.includes\('public_intakes\.review\.branch'\)/,
    );
    assert.match(
        patients,
        /label: 'Today',[\s\S]*?show: permissions\.includes\('visits\.view\.branch'\)/,
    );
    assert.match(patients, /\]\.filter\(\(tab\) => tab\.show\)/);
});
