import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// REG-6: the phone number box must be able to shrink. Without a percentage width its built-in width (about 244 px)
// sets the minimum of the form's single mobile column, and /patients/create and /edit were 433 px wide on a phone.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const phone = read('resources/js/components/patient/PhoneInput.vue');

test('the phone number box can shrink inside a narrow column', () => {
    const input = phone.match(/<input[\s\S]*?type="tel"[\s\S]*?\/>/)?.[0] ?? '';
    assert.ok(input, 'the tel input exists');
    const classes = input.match(/class="([^"]+)"/)?.[1].split(/\s+/) ?? [];

    for (const name of ['w-full', 'min-w-0', 'sm:flex-1']) {
        assert.ok(classes.includes(name), `tel input has ${name}`);
    }

    // A bare flex-1 in the stacked (column) row sets the box's height basis to 0 and collapses it.
    assert.ok(!classes.includes('flex-1'), 'tel input has no bare flex-1');
});

test('below sm the country list stacks above the number box', () => {
    // Rebuild page 2 (owner, 21 Dec 2026): the prototype's boxed look (Register visit) keeps the country beside the number.
    assert.match(
        phone,
        /<div\s+class="flex flex-col gap-2 sm:flex-row"\s+:class="\{ 'min-w-0 !flex-row !gap-1\.5': box \}"\s*>/,
    );
    // The country list is the shared OperationalSelect; its trigger carries the width classes.
    const select = phone.match(/<OperationalSelect[\s\S]*?\/>/)?.[0] ?? '';
    assert.ok(select, 'the country list is the shared OperationalSelect');
    const classes =
        select.match(/trigger-class="([^"]+)"/)?.[1].split(/\s+/) ?? [];

    for (const name of ['w-full', 'sm:w-36', 'min-w-0']) {
        assert.ok(classes.includes(name), `country list has ${name}`);
    }
});

test('each identifier box on Patient create is a shrinkable one-column grid on phones', () => {
    const create = read('resources/js/pages/Patient/Create.vue');
    assert.match(
        create,
        // Page review (4 Dec 2026): the IC row sits inside Identity, so it has no box of its own.
        // Redesign round 2 B (owner OK 9 Dec 2026): a compact ID-type, country and number row fits the half-width column.
        // Input fields restyle (21 Dec 2026, waiting for the owner's OK): the ID type takes its own row so the
        // country and number labels fit on one line on the field's edge.
        /class="grid grid-cols-1 gap-3 sm:grid-cols-\[10\.5rem_minmax\(0,1fr\)\]"/,
    );
    assert.match(
        create,
        /class="h-10 w-full min-w-0 rounded-md border bg-background px-3 text-sm uppercase"/,
    );
    assert.match(
        create,
        // UI-P1-6 (owner standing OK, 16 Dec 2026): the IC box's hint comes from identityAttrs (an example IC or "Passport number").
        /autocomplete="off"\s+class="h-10 w-full min-w-0 rounded-md border bg-background px-3 text-sm"\s+v-bind="\s*identityAttrs\(/,
    );
});
