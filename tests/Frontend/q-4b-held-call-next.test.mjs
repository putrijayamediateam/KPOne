import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Q-4b Call next from a held consultation (owner decisions 2026-11-06; Yasmin's sketch).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const show = read('resources/js/pages/Clinical/Show.vue');
const held = read('resources/js/components/queue/HeldCallNext.vue');
const control = read('resources/js/components/queue/CallNextControl.vue');

// Prototype (owner, 21 Dec 2026): the consultation page no longer offers Call next (the doctor calls from the queue
// board); the held line stays and HeldCallNext is kept for the board.
test('the consultation page has no Call next; the held line stays', () => {
    assert.match(
        show,
        /v-if="clinical\.hold\.isHeld"[\s\S]*?data-testid="held-notice"/,
    );
    assert.doesNotMatch(show, /<HeldCallNext/);
    assert.doesNotMatch(show, /<CallNextControl/);
});

test('the held control reads the doctor’s own block from the server and keeps it fresh', () => {
    assert.match(held, /`\/queue\/call-next\?\$\{params\}`/);
    assert.match(held, /expected_branch_id: String\(branchId\)/);
    assert.match(held, /const POLL_MS = 10_000;/);
    assert.match(held, /document\.addEventListener\('visibilitychange'/);
    assert.match(held, /document\.removeEventListener\('visibilitychange'/);
    // The dialog waits for the new block before it asks again.
    assert.match(
        held,
        /block\.value = result\.callNext;[\s\S]{0,200}?\/\/ The dialog reads the new block right after this resolves\.\s*await nextTick\(\);/,
    );
    assert.match(held, /:refresh="load"/);
    assert.match(held, /:from-visit="visitNumber"/);
    assert.match(
        held,
        /emit\(\s*'available',\s*result\.callNext\?\.state === 'ready' &&\s*result\.callNext\.candidate !== null,?\s*\)/,
    );
    assert.match(
        held,
        /onBeforeUnmount\(\(\) => \{\s*emit\('available', false\);/,
    );
});

test('Mira: the sentence never promises what is unavailable', () => {
    // A failed read turns the offer off; a superseded read waits for the newer one.
    assert.match(held, /emit\('available', false\);\s*throw error;/);
    assert.match(
        held,
        /if \(lifecycle\.canRun\(\) && newer !== null\) \{\s*return newer;/,
    );
});

test('a call from a held consultation names that consultation so a refusal returns to it', () => {
    assert.match(control, /fromVisit\?: string;/);
    assert.match(
        control,
        /\.\.\.\(props\.fromVisit\s*\?\s*\{ from: 'consultation', from_visit: props\.fromVisit \}\s*:\s*\{\}\)/,
    );
    // Still exactly one POST, only from submit().
    assert.equal(control.match(/router\.post\(/g)?.length, 1);
});

test('Daniel: a swapped patient is shown in the warning tone and read once', () => {
    assert.match(
        control,
        /class="-mt-2 flex items-start gap-2 rounded-lg border border-warning\/25 bg-warning\/10 px-3 py-2 text-xs text-warning-strong"\s*data-testid="call-next-notice"/,
    );
    assert.match(
        control,
        /<TriangleAlert\s+class="mt-px size-3\.5 shrink-0"\s+aria-hidden="true"\s*\/>/,
    );
    assert.equal(control.match(/aria-live="polite"/g)?.length, 1);
});
