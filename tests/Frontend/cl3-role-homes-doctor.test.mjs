import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const next = readFileSync(
    'resources/js/components/spaces/NextThings.vue',
    'utf8',
);
const day = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');

test('the doctor sees Waiting for me, longest first, from their own queue rows', () => {
    assert.match(next, /t\.kind === 'call' \|\| t\.kind === 'consult'/);
    assert.match(next, /'Waiting for me, longest first'/);
    assert.match(next, /'Waiting, longest first'/);
});

test('a waiting row shows the triage zone as a dot plus a word, and No triage yet when untriaged', () => {
    assert.match(next, /data-test="waiting-zone"/);
    assert.match(next, /Red zone[\s\S]*Yellow zone[\s\S]*Green zone/);
    assert.match(next, /data-test="waiting-no-triage"/);
    assert.match(next, /No triage yet/);
});

test('the hero shows My room today and MMC verified only when the server sent them, and the refresh keeps them current', () => {
    assert.match(day, /v-if="room"[\s\S]*?data-test="day-room"/);
    assert.match(day, /v-if="mmc"[\s\S]*?data-test="day-mmc"/);
    assert.match(day, /MMC verified/);
    assert.match(day, /No room chosen yet/);
    const only = day.slice(
        day.indexOf('useLiveRefresh(['),
        day.indexOf(']);', day.indexOf('useLiveRefresh([')),
    );
    assert.match(only, /'room'/);
    assert.match(only, /'mmc'/);
});

test('Daniel on #1478: a patient is not repeated, the chips share a line and the priority is shown once', () => {
    const next = readFileSync(
        'resources/js/components/spaces/NextThings.vue',
        'utf8',
    );
    const day = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');
    const css = readFileSync('resources/css/space-shell-layout.css', 'utf8');
    // Your next things leaves out what the waiting list already shows, and hides itself when nothing else is left.
    assert.match(next, /const nextRows = computed/);
    assert.match(next, /v-for="\(t, i\) in nextRows"/);
    assert.match(
        next,
        /nextRows\.value\.length > 0 \|\| block\.value\.things\.length === 0/,
    );
    // No separate Next things tile.
    assert.doesNotMatch(day, /label: 'Next things'/);
    // Zone and wait chips are one group, on one line.
    assert.match(next, /<span class="day-chips"/);
    assert.match(
        css,
        /\.day-chips \{\s*display: inline-flex;\s*flex-wrap: wrap/,
    );
    // The priority is a chip from the flag, not a word in the title.
    assert.match(next, /t\.urgent/);
    assert.doesNotMatch(next, /startsWith\('Urgent'\)/);
});
