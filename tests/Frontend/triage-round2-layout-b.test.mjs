import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Redesign round 2 (owner, 9 Dec 2026, layout B): the zone pill and Save triage in a dark island on the title row, the
// patient's details in one strip, six readings on one row, and the zone details beside the signs.
const page = readFileSync(
    new URL('../../resources/js/pages/Triage/Show.vue', import.meta.url),
    'utf8',
);
const loose = page.replace(/\s+/g, ' ');

test('the title row holds a dark island with the suggested zone, the zone pill and Save triage', () => {
    const island = page.slice(page.indexOf('data-testid="triage-island"'));
    assert.match(
        island,
        /^[^>]*bg-\[#1c1c1e\][^>]*ring-1 ring-white\/10[^>]*dark:bg-\[#2c2c2e\]/,
    );
    assert.match(loose, /<template v-if="!readOnly" #actions>/);
    assert.match(island, /Suggested \{\{ zoneLabel\(assessment\.zone\) \}\}/);
    // The pill only shows with a guideline's suggestion, as before.
    assert.match(
        loose,
        /<fieldset v-if="assessment && form\.chosen_zone" class="max-sm:w-full" >/,
    );
    assert.match(loose, /:aria-pressed="form\.chosen_zone === zone"/);
    assert.match(
        loose,
        /form="triage-form" class="h-11 shrink-0 rounded-full px-5 max-lg:hidden lg:h-9"/,
    );
});

test('one patient strip, six readings on one row, the branch in the description', () => {
    assert.match(loose, /data-testid="triage-patient-card"/);
    assert.match(loose, /data-testid="triage-latest"/);
    assert.match(loose, /None for this visit/);
    assert.match(
        page,
        /lg:grid-cols-\[minmax\(0,1\.5fr\)_repeat\(5,minmax\(0,1fr\)\)\]/,
    );
    assert.match(page, /\$\{branchName \? ` · \$\{branchName\}` : ''\}/);
    assert.doesNotMatch(page, /<aside/);
    assert.doesNotMatch(
        page,
        /lg:hidden"\s+data-testid="triage-patient-summary"/,
    );
});
