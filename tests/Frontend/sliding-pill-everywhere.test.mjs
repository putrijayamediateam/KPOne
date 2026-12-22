import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

// Owner, 7 Dec 2026 (page review 15): every pill choice slides one highlight to the chosen option, with the same
// smooth animation as the triage zone.
const root = fileURLToPath(new URL('../../', import.meta.url));
const read = (path) => readFileSync(join(root, path), 'utf8');
const pill = read('resources/js/components/ui/sliding-pill/SlidingPill.vue');
const css = read('resources/css/app.css');

const vueFiles = (dir) =>
    readdirSync(join(root, dir)).flatMap((name) => {
        const path = join(dir, name);

        return statSync(join(root, path)).isDirectory()
            ? vueFiles(path)
            : path.endsWith('.vue')
              ? [path]
              : [];
    });

test('one pill, one animation: 0.3 s ease-out, still for reduced motion, no slide on first showing', () => {
    assert.match(
        pill,
        /transition-\[translate,width,height,background-color\] duration-300/,
    );
    assert.match(pill, /ease-out motion-reduce:transition-none/);
    // First showing and size-only changes snap; only a new choice slides.
    assert.match(
        pill,
        /const snap = async \(next: Box\) => \{\s+animate\.value = false;/,
    );
    assert.match(
        pill,
        /if \(newChoice\) \{\s+slidUntil = Date\.now\(\) \+ SLIDE_MS;\s+box\.value = next;/,
    );
    assert.match(
        pill,
        /\} else \{\s+\/\/ The same choice only changed size[^\n]*\n\s+await snap\(next\);/,
    );
    assert.match(pill, /aria-hidden="true"/);
    assert.match(pill, /pointer-events-none absolute/);
});

test('it follows the chosen option by its aria state or a checked radio, and hands over only once placed', () => {
    for (const state of [
        '[aria-pressed="true"]',
        '[aria-checked="true"]',
        '[aria-selected="true"]',
        '[aria-current="page"]',
        ':has(input:checked)',
    ]) {
        assert.ok(pill.includes(state), state);
    }

    assert.match(pill, /new MutationObserver\(\(\) => void place\(\)\)/);
    assert.match(pill, /group\.addEventListener\('change', place\)/);
    assert.match(pill, /group\?\.classList\.add\('kp-sliding'\)/);
    assert.match(
        css,
        /\.kp-sliding > :not\(\.kp-pill, \.absolute, \.sr-only\)/,
    );
    assert.match(css, /background-color: transparent !important;/);
});

test('the shared tabs slide in their pill and segmented looks, and every hand-made pill group uses it', () => {
    assert.match(
        read('resources/js/components/ui/tabs/OperationalTabs.vue'),
        /<SlidingPill v-if="variant === 'segmented' \|\| variant === 'pill'" \/>/,
    );

    // A pill track is a rounded grey group of options; each one must carry the sliding pill.
    const missing = vueFiles('resources/js').filter((path) => {
        const source = read(path);
        const tracks =
            source.match(
                /class="[^"]*rounded-full bg-muted p-(?:\[3px\]|1|0\.5)[^"]*"/g,
            ) ?? [];
        // An icon circle (size-*) is not a group of options.
        const groups = tracks.filter((track) => !/\bsize-/.test(track));

        return groups.length > (source.match(/<SlidingPill/g) ?? []).length;
    });

    assert.deepEqual(missing, []);
});

test('Today, Online Check-in Requests and Patients are one remembered group on both pages, so the pill crosses pages', () => {
    const board = read('resources/js/pages/Registration/Index.vue');
    const patients = read('resources/js/components/patient/PatientsFrame.vue');

    // Rebuild page 1 (owner, 21 Dec 2026): the board's view tabs are the prototype's grey pill group (no sliding pill).
    // Rebuild page 7 (owner, 22 Dec 2026): the Patients header has the same grey pill group, Patients chosen in white.
    assert.match(patients, /href: '\/registration'/);
    assert.match(
        patients,
        /:aria-current="pill\.label === 'Patients' \? 'page' : undefined"/,
    );

    assert.match(board, /@click="selectView\(tab\.value\)"/);
    assert.match(
        board,
        /v-if="can\('patients\.search\.organisation'\)"\s+href="\/patients"/,
    );
    assert.match(pill, /group\.addEventListener\('click', note, true\)/);
    assert.match(pill, /Date\.now\(\) - note\.at > REMEMBER_MS/);
});
