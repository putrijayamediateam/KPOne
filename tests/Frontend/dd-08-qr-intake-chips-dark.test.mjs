import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// DD-08 (Patients & Registration part): the QR intake status chips use theme tokens, as the board chips do (DD-38),
// so they read in dark mode.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const table = read('resources/js/components/registration/QrIntakeTable.vue');

// Rebuild page 5 (owner, 22 Dec 2026, "sama mcm prototype"): the chips take the prototype's tones (blue Waiting, amber
// Being checked or Asked to correct, green Accepted, red Rejected, grey quiet states), each with a dark variant.
test('QR intake chips use the prototype tones, each with a dark variant', () => {
    assert.match(table, /'bg-\[#e8f0fe\] text-\[#1a4fa0\] dark:bg-primary\/20/);
    assert.match(table, /'bg-\[#e3f4e8\] text-\[#1d6b34\] dark:bg-success\/20/);
    assert.match(
        table,
        /'bg-\[#fde7e9\] text-\[#a3121c\] dark:bg-destructive\/20/,
    );
    assert.match(table, /'bg-\[#fff4dc\] text-\[#7a4f00\] dark:bg-warning\/20/);
    assert.match(table, /'bg-\[#ececf0\] text-\[#48484a\] dark:bg-muted/);
});

test('every QR intake chip is a round pill, and no pale palette colour is left', () => {
    assert.match(
        table,
        /rounded-full px-\[9px\] py-0\.5 text-\[12px\] font-bold/,
    );
    assert.match(table, /:class="chipTone\(item\)"/);
    assert.doesNotMatch(
        table,
        /\b(?:bg|text)-(?:amber|emerald|red|rose|pink|green)-\d/,
    );
});
