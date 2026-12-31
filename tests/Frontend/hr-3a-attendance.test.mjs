import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

// HR-3a attendance (owner 2026-11-06; Daniel's early look folded in, HR-PLAN 9.6).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const source =
    read('resources/js/pages/HR/Attendance.vue') +
    read('resources/js/composables/hr/useAttendancePage.ts');
const template = parse(source).descriptor.template.content;
const roster = read('resources/js/pages/HR/Roster.vue');
// Owner, 29 Dec 2026: the day's people and the requests are parts of their own.
const dir = 'resources/js/components/hr/attendance/';
const team = read(`${dir}TeamAttendance.vue`);
const requests = read(`${dir}TimeRequests.vue`);

test('the page compiles', () => {
    assert.deepEqual(
        compileTemplate({
            id: 'hr-attendance',
            source: template,
            filename: 'Attendance.vue',
        }).errors,
        [],
    );
});

test('Clock in and Clock out are links to Me; Done for today stays', () => {
    assert.match(
        template,
        /<Link\s+:href="clockOnMe"\s+data-test="clock-in-on-me"\s*>Clock\s+in\s+on\s+My\s+day/,
    );
    assert.match(
        template,
        /<Link\s+:href="clockOnMe"\s+data-test="clock-out-on-me"\s*>Clock\s+out\s+on\s+My\s+day/,
    );
    assert.match(source, /const clockOnMe = '\/my-day';/);
    assert.match(template, /data-test="done-today"/);
    assert.doesNotMatch(template, /press\(|confirmOut|Clock out now\?/);
});

test('the ticking server time is never in a live region; one polite region announces state changes', () => {
    assert.equal((template.match(/aria-live=/g) ?? []).length, 1);
    assert.match(
        template,
        /aria-live="polite"[^>]*data-test="clock-announcer"/,
    );
    assert.match(template, /data-test="server-time"/);
    const timeLine = template.slice(
        template.indexOf('data-test="server-time"') - 120,
        template.indexOf('data-test="server-time"'),
    );
    assert.doesNotMatch(timeLine, /aria-live/);
    assert.match(
        source,
        /Date\.parse\(props\.attendance\.my\.serverNow\) - Date\.now\(\)/,
    );
});

test('the privacy line says the time and a photo are recorded', () => {
    // HR-PHOTO (owner-approved change, 2026-11-12): every press carries a live photo, so the line says so.
    assert.match(
        template,
        /KPJaya\s+records\s+the\s+time\s+and\s+a\s+photo\s+of\s+you\s+at\s+each\s+press\.\s+HR\s+can\s+see\s+it\.\s+Kept\s+for\s+7\s+years\./,
    );
    // One Clock in: the camera lives in the shared ClockPhotoDialog and opens from Me; this page never opens it and
    // never takes a file upload.
    assert.doesNotMatch(source, /useClockPhoto\(\)/);
    assert.doesNotMatch(source, /getUserMedia|capture=/);
});

test('one status chip a row, always with words, the other flags in grey words; corrections show recorded beside new', () => {
    assert.match(
        team,
        /:class="\s*HR_CHIP\[\s*dayLook\(r, !!review\.isToday\)\.tone\s*\]\s*"\s*>\{\{\s*dayLook\(r, !!review\.isToday\)\.text/,
    );
    assert.match(
        team,
        /v-if="small\(r\)"\s+class="[^"]*text-muted-foreground"/,
    );
    assert.match(team, /correctionOf\(r\) && 'Correction waiting'/);
    assert.match(
        source,
        /Recorded: \$\{correction\.recordedOut \?\? 'none'\} · New:/,
    );
    assert.match(template, /Do not write medical details here\./);
});

test('review has a summary line, one Approve a row, Reject in the pop-up, and the question before either is saved', () => {
    assert.match(team, /data-test="review-summary"/);
    assert.match(
        requests,
        /v-if="r\.canDecide"\s+:class="HR_ROW"\s+@click\.stop="act\('approve', r\)"/,
    );
    assert.match(
        requests,
        /variant="outline"\s+class="text-destructive[^"]*"\s+@click="act\('reject', request\)"/,
    );
    assert.match(requests, /emit\('decide', r, mode === 'approve'\)/);
    assert.match(template, /@decide="openDecision"/);
    assert.match(template, /'Approve correction'/);
});

test('My roster links to My day and to Open shifts, both outline', () => {
    // Owner, 28 Dec 2026: both are outline buttons in the HR prototype.
    assert.match(
        roster,
        /v-if="roster\.my\.canClock"\s+as-child\s+variant="outline"/,
    );
    assert.match(
        roster,
        /v-if="roster\.my\.canAskOpenShifts"\s+as-child\s+variant="outline"/,
    );
    assert.match(
        roster,
        /href="\/my-day" data-test="roster-clock-link"\s*>Clock in on My day/,
    );
});

test('a clock refusal is read once and the branch hint is muted text only before clocking in', () => {
    assert.match(template, /<InputError :message="errors\.clock" \/>/);
    assert.match(
        template,
        /attendance\.my\.state === 'out' &&\s+attendance\.my\.refusal/,
    );
    assert.match(template, /data-test="clock-refusal"/);
    const watcher = source.slice(
        source.indexOf('const announcement'),
        source.indexOf('// ---- Clock in and out'),
    );
    assert.doesNotMatch(watcher, /errors\.value\.clock/);
});
