import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 17 (owner, 7 Dec 2026, layout C): the doctor's own Consultation queue in two panes.
const page = readFileSync(
    new URL('../../resources/js/pages/Queue/Index.vue', import.meta.url),
    'utf8',
);
// Clinic operation build (owner, 19-20 Dec 2026): one layout for both scopes, like the Registration board; the doctor's
// dark island and the helpful info column are gone.
const own = page;

test('the doctor sees the board itself: My room today, Call next and the sound beside the status pills, no island', () => {
    assert.doesNotMatch(page, /data-testid="queue-island"/);
    assert.doesNotMatch(page, /const withYouNow/);
    const tools = page.indexOf('data-testid="my-queue-tools"');
    assert.ok(page.indexOf('data-testid="queue-tab-strip"') < tools);
    assert.ok(tools < page.indexOf('data-testid="doctor-room-choice"'));
    assert.match(
        page,
        /v-if="\s*live\.scope === 'own' &&\s*live\.callNext &&\s*activeTab !== 'held'\s*"[\s\S]*?<CallNextControl/,
    );
    // Rebuild page 8 (owner, 22 Dec 2026): one card; Call next sits above the rows.
    assert.ok(page.indexOf('<CallNextControl') < page.indexOf('from="queue"'));
});

test('there is no helpful info column', () => {
    assert.doesNotMatch(page, /HelpfulInfoPanel|showHelpfulInfo/);
});

test('the urgency pills slide and apply at once; the counts show once, on the status pills', () => {
    // Rebuild page 8 (owner, 22 Dec 2026): the prototype's urgency pills (white chosen pill, no slide).
    assert.match(
        own,
        /role="group"\s*aria-label="Urgency"[\s\S]{0,300}<button/,
    );
    assert.match(
        page,
        /const chooseUrgency = \(value: string\) => \{[\s\S]*?void applyFilters\(\);/,
    );
    assert.doesNotMatch(own, /<MyQueueMetrics/);
    assert.match(own, /data-testid="queue-tab-strip"/);
});

test('an opened row is soft grey in every cell, on the queue and on Registration', () => {
    for (const path of [
        // The Registration rows open the visit pop-up instead of a details row (clinic operation build, 20 Dec 2026).
        'resources/js/components/patient-board/MyQueueBoardRows.vue',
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

// Rebuild page 7 (owner, 22 Dec 2026): the pills live in the Patients header and are named as in the prototype.
test('the Patients page shows Registration board and Check-in requests only to people who may open them', () => {
    const patients = readFileSync(
        new URL(
            '../../resources/js/components/patient/PatientsFrame.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(
        patients,
        /label: 'Check-in requests',[\s\S]*?show: permissions\.value\.includes\('public_intakes\.review\.branch'\)/,
    );
    assert.match(
        patients,
        /label: 'Registration board',[\s\S]*?show: permissions\.value\.includes\('visits\.view\.branch'\)/,
    );
    assert.match(patients, /\]\.filter\(\(pill\) => pill\.show\)/);
});
