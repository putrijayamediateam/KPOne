// Page review, page 87 (owner, 9 Dec 2026): Staff files in layout B, under the People hub.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const records = read('resources/js/pages/HR/Records.vue');
const composable = read('resources/js/composables/hr/useRecordsPage.ts');
const hub = read('resources/js/components/hr/HrHubTabs.vue');
const flat = records.replace(/\s+/g, ' ');

test('People hub: the hub tabs beside the title and the sections as sliding pills with a blue count badge', () => {
    assert.match(
        flat,
        /<template #title-extra> <HrHubTabs hub="people" :current=" records\.tab === 'payslips' \? 'payslips' : 'records' " :own="records\.tab !== 'files'" \/>/,
    );
    assert.match(flat, /aria-label="Staff file sections"/);
    assert.match(flat, /<SlidingPill remember="hr-records-tabs" \/>/);
    assert.match(
        records,
        /rounded-full bg-primary px-1\.5 py-px text-\[11px\] font-semibold tabular-nums text-primary-foreground/,
    );
    assert.doesNotMatch(records, /<OperationalTabs/);
    assert.doesNotMatch(composable, /`Staff files \(\$\{/);
    assert.match(composable, /value === 'files' && props\.records\.files/);
    assert.match(hub, /people: \{\s+label: 'People',/);
    assert.match(hub, /notices: \{\s+label: 'Notices',/);
});

test('layout B: the list pane with All, Needs attention and Locums pills, and the chosen person beside it', () => {
    assert.match(
        records,
        /lg:grid-cols-\[minmax\(0,1\.3fr\)_minmax\(0,1fr\)\]/,
    );
    assert.match(flat, /data-test="files-list-pane"/);
    assert.match(flat, /role="group" aria-label="Show staff"/);
    assert.match(flat, /:aria-pressed="listFilter === option\.key"/);
    assert.match(records, /label: 'Needs attention'/);
    assert.match(records, /label: 'Locums'/);
    assert.match(flat, /:aria-pressed="chosenId === row\.id"/);
    assert.match(flat, /data-test="chosen-file"/);
    assert.match(flat, /rgba\(0,122,255,0\.16\)/);
    assert.match(records, /:href="`\/hr\/records\/\$\{chosen\.id\}`"/);
    assert.match(
        flat,
        /<HelpfulInfo :about="filesHelpAbout" :tips="filesHelpTips" \/>/,
    );
});

test('layout B: the server search and filters are unchanged, and the list pills only narrow the loaded rows', () => {
    assert.match(flat, /@submit\.prevent="applyFilters"/);
    assert.match(
        composable,
        /router\.get\(\s+'\/hr\/records',\s+\{\s+tab: 'files',/,
    );
    assert.match(
        records,
        /const shownRows = computed\(\(\) =>\s+\(files\.value\?\.rows \?\? \[\]\)\.filter/,
    );
});

test('soft cards: no outlined cards left on the page or the export card', () => {
    assert.doesNotMatch(records, /rounded-xl border bg-card/);
    assert.doesNotMatch(
        read('resources/js/components/hr/records/OutsideExportCard.vue'),
        /rounded-xl border bg-card/,
    );
    assert.match(
        records,
        /rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white\/5/,
    );
});
