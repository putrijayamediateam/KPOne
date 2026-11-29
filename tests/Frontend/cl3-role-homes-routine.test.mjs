import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const routine = readFileSync('resources/js/components/MyRoutine.vue', 'utf8');

test('starter suggestions are chips the person taps; nothing is added for them', () => {
    assert.match(routine, /data-test="routine-suggestions"/);
    assert.match(routine, /v-if="routine\.suggestions\?\.length && !full"/);
    assert.match(routine, /@click="addSuggestion\(s\)"/);
    // A tap adds through the same endpoint, lock version and idempotency key as a typed item.
    const fn = routine.slice(
        routine.indexOf('const addSuggestion'),
        routine.indexOf('const rename = '),
    );
    assert.match(fn, /lock_version: props\.routine\.lockVersion/);
    assert.match(fn, /idempotency_key: addKey\.value/);
    assert.doesNotMatch(routine, /onMounted|watchEffect|immediate/);
});

test('a suggestion chip is a 44 px target on a phone', () => {
    assert.match(routine, /@click="addSuggestion\(s\)"/);
    const chip = routine.slice(
        routine.indexOf('data-test="routine-suggestions"'),
    );
    assert.match(chip, /max-lg:min-h-11/);
});

test('Daniel on #1487: the suggestions sit in two columns and wrap their text, so the routine card stays short', () => {
    const chip = routine.slice(
        routine.indexOf('data-test="routine-suggestions"'),
    );
    assert.match(chip, /<ul class="grid grid-cols-2 gap-2">/);
    assert.match(chip, /whitespace-normal/);
    assert.match(chip, /max-lg:min-h-11/);
});

test('Daniel on #1487: the hero stretches to the row so a taller routine card leaves no gap under it', () => {
    const css = readFileSync('resources/css/space-shell-layout.css', 'utf8');
    assert.match(
        css,
        /\.day-hero \{\s*grid-column: span 2;[\s\S]*?align-self: stretch/,
    );
});
