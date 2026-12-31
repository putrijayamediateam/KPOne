// Staff files rebuilt from the owner's HR prototype (29 Dec 2026): the people on the left, everything about the chosen one on
// the right. It replaces layout B of 9 Dec 2026.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const records = read('resources/js/pages/HR/Records.vue');
const frame = read('resources/js/components/hr/records/StaffFilesFrame.vue');
const hub = read('resources/js/components/hr/HrHubTabs.vue');
const flat = records.replace(/\s+/g, ' ');
const flatFrame = frame.replace(/\s+/g, ' ');

test('People hub: the hub tabs under the title; the pages of My Employment keep theirs beside it', () => {
    assert.match(flatFrame, /<HrHubTabs hub="people" current="records" \/>/);
    assert.match(
        flat,
        /<template #title-extra> <HrHubTabs hub="people" :current=" records\.tab === 'payslips' \? 'payslips' : 'records' " own \/>/,
    );
    assert.doesNotMatch(records + frame, /<OperationalTabs|<HelpfulInfo/);
    assert.match(hub, /people: \{\s+label: 'People',/);
    assert.match(hub, /notices: \{\s+label: 'Notices',/);
});

test('the list pane with All, Needs attention and Locums pills, and the first person beside it', () => {
    assert.match(flatFrame, /data-test="files-list-pane"/);
    assert.match(frame, /label: 'Needs attention'/);
    assert.match(frame, /label: 'Locums'/);
    assert.match(flatFrame, /:href="`\/hr\/records\/\$\{row\.id\}`"/);
    assert.match(frame, /'row-chosen'/);
    assert.match(
        flat,
        /<StaffFile v-else-if="records\.files && records\.file"/,
    );
});

test('search, pills and filters narrow the people already loaded; a filter in an old link can be cleared', () => {
    assert.match(frame, /props\.files\.rows\.filter\(/);
    assert.match(flatFrame, /data-test="files-filter"/);
    assert.match(frame, /router\.get\('\/hr\/records', \{ tab: 'files' \}\)/);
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
