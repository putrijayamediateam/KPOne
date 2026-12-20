import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const loadReading = async () => {
    const ts = (await import('typescript')).default;
    const js = ts.transpileModule(
        readFileSync(
            new URL(
                '../../resources/js/lib/triage-reading.ts',
                import.meta.url,
            ),
            'utf8',
        ),
        {
            compilerOptions: {
                target: ts.ScriptTarget.ES2022,
                module: ts.ModuleKind.ES2022,
            },
        },
    ).outputText;

    return import(
        `data:text/javascript;base64,${Buffer.from(js).toString('base64')}`
    );
};

// Page review 15 (owner, 7 Dec 2026): the triage form uses layout C, reading tiles and one zone card in the suggested
// zone's colour that holds the zone choice and Save.
const page = readFileSync(
    new URL('../../resources/js/pages/Triage/Show.vue', import.meta.url),
    'utf8',
);
const loose = page.replace(/\s+/g, ' ');

test('the header leads with the patient and uses the one back button', () => {
    assert.match(loose, /<PageHeader :title="visit\.patientName"/);
    assert.match(
        loose,
        // Owner, 20 Dec 2026: triage is a pop-up over the Registration board; back goes to the board.
        /<BackLink href="\/registration" label="Registration board" \/>/,
    );
    assert.doesNotMatch(page, /Back to Triage tab/);
});

test('each reading is a tile, blood pressure one tile of two, with the earlier reading shown', () => {
    assert.match(page, /parts: \['systolic_bp', 'diastolic_bp'\]/);
    assert.match(loose, /v-for="tile in tiles"/);
    assert.match(loose, /v-for="\(key, index\) in tile\.parts"/);
    assert.match(page, /props\.latest\?\.readings\[key\] \?\? null/);
    assert.match(loose, /Earlier \{\{ earlier\(key\) \}\}/);
    // Each input keeps its own label for screen readers.
    assert.match(loose, /:for="`triage-\$\{key\}`" class="sr-only"/);
});

test('the zone card takes the suggested zone colour only once something is entered, and says why', () => {
    assert.match(
        loose,
        /assessment && anythingEntered \? zoneWash\(assessment\.zone\) : 'bg-card'/,
    );
    assert.match(page, /'A red flag is ticked\.'/);
    assert.match(page, /past the \$\{result\.zone\} limit\./);
    assert.match(
        loose,
        /\{\{ missingNames\.length \}\} of \{\{ fields\.length \}\} readings blank/,
    );
});

// Redesign round 2 B (owner OK 9 Dec 2026): Save moved from the sticky zone card to the dark island on the title row.
test('Save lives in the dark island, and a pinned bar repeats it on a phone', () => {
    assert.equal(page.match(/form="triage-form"/g)?.length, 2);
    assert.match(loose, /data-testid="triage-phone-save"/);
    assert.match(loose, /data-testid="triage-island"/);
});

test('the reason uses the shared select and the selected zone is tinted in its own colour', () => {
    assert.match(
        loose,
        /<OperationalSelect id="triage-reason" v-model="reasonValue"/,
    );
    assert.doesNotMatch(page, /<select/);
    // Redesign round 2 B (owner OK 9 Dec 2026): a chosen sliding pill is never bold (playbook section 3).
    assert.match(loose, /form\.chosen_zone === zone \? zoneOnPill\(zone\)/);
    assert.doesNotMatch(page, /`font-semibold \$\{zoneOnPill\(zone\)\}`/);
});

test('ticked red flags and yellow signs are tinted chips with a check, the box hidden but focusable', () => {
    assert.match(
        loose,
        /form\.red_flag_codes\.includes\(sign\.code\) \? 'bg-destructive\/10/,
    );
    assert.match(
        loose,
        // Redesign round 2 B (owner OK 9 Dec 2026): the formatter now keeps this call on one line.
        /form\.yellow_sign_codes\.includes\(\s?sign\.code,?\s?\) \? 'bg-warning-wash/,
    );
    assert.equal(page.match(/class="sr-only"\n\s+\/><Check/g)?.length, 2);
    assert.match(page, /has-\[input:focus-visible\]:ring-2/);
});

test('no outlined boxes: tiles, cards and the zone card are soft cards, state shows as a tint', () => {
    // Owner, 7 Dec 2026: border lines made the page feel like the old system.
    assert.doesNotMatch(page, /rounded-xl border/);
    assert.doesNotMatch(page, /border-input/);
    assert.match(
        loose,
        /tileZone\(tile\.parts\) \? zoneWash\(tileZone\(tile\.parts\)!\) : 'bg-card'/,
    );
    assert.match(page, /focus-within:ring-2 focus-within:ring-primary\/40/);
    assert.match(page, /@click="focusTile\(\$event, tile\.parts\)"/);
});

test('the chosen zone is one pill that slides between the three, in the zone colour', () => {
    // The shared sliding pill (owner, 7 Dec 2026: every pill uses the same animation).
    assert.match(
        loose,
        /<SlidingPill :pill-class=" form\.chosen_zone \? `shadow-sm \$\{zonePill\(form\.chosen_zone\)\}`/,
    );
    // The tick replaces the dot on the chosen zone, so Green and Yellow are not cramped.
    assert.match(
        loose,
        /<Check v-if="form\.chosen_zone === zone"[^>]*\/> <span v-else/,
    );
});

test('a reading cannot run long, and the cursor moves on once it cannot take another digit', () => {
    for (const [key, max, places] of [
        ['systolic_bp', 300, 0],
        ['diastolic_bp', 200, 0],
        ['pulse_bpm', 250, 0],
        ['temperature_celsius', 45, 1],
        ['spo2_percent', 100, 0],
        ['weight_kg', 300, 1],
        ['height_cm', 250, 1],
    ]) {
        assert.match(
            loose,
            new RegExp(
                `key: '${key}',[^}]*max: ${max}, places: ${places},? \\}`,
            ),
            key,
        );
    }

    // Only typing moves on; deleting a digit never jumps away.
    assert.match(page, /inputType\?\.startsWith\('insert'\)/);
    assert.match(loose, /@input="typeReading\(key, \$event\)"/);
    assert.match(loose, /:maxlength=/);
});

test('typing rules: no thousands, a missed point is put back, and complete means no more digits fit', async () => {
    const { tidyReading, readingComplete } = await loadReading();
    const systolic = { max: 300, places: 0 };
    const diastolic = { max: 200, places: 0 };
    const temperature = { max: 45, places: 1 };
    const spo2 = { max: 100, places: 0 };
    const weight = { max: 300, places: 1 };
    const height = { max: 250, places: 1 };

    assert.equal(tidyReading('1208', systolic), '120');
    assert.equal(tidyReading('12a0', systolic), '120');
    assert.equal(tidyReading('12.5', systolic), '125');
    assert.equal(tidyReading('375', temperature), '37.5');
    assert.equal(tidyReading('37.', temperature), '37.');
    assert.equal(tidyReading('37.55', temperature), '37.5');
    assert.equal(tidyReading('655', weight), '65.5');
    assert.equal(tidyReading('120', weight), '120');
    assert.equal(tidyReading('1655', height), '165.5');
    assert.equal(tidyReading('1000', spo2), '100');

    assert.equal(readingComplete('12', systolic), false);
    assert.equal(readingComplete('120', systolic), true);
    assert.equal(readingComplete('90', systolic), true);
    assert.equal(readingComplete('80', diastolic), true);
    assert.equal(readingComplete('11', diastolic), false);
    assert.equal(readingComplete('37', temperature), false);
    assert.equal(readingComplete('37.5', temperature), true);
    assert.equal(readingComplete('98', spo2), true);
    assert.equal(readingComplete('10', spo2), false);
    assert.equal(readingComplete('', systolic), false);
});
