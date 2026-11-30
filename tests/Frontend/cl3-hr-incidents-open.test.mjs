import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const page = read('resources/js/pages/HR/Incidents.vue');
const composable = read('resources/js/composables/hr/useIncidentsPage.ts');
const panel = read('resources/js/components/hr/incidents/OpenReport.vue');

test('choosing a row asks the server for that one report; nothing opens by itself', () => {
    // A manager's open is recorded by the server, so the page never opens a report on load.
    assert.match(composable, /const openReport = \(id: string\) =>/);
    assert.match(composable, /open: id/);
    assert.match(composable, /only: \['incidents'\]/);
    assert.match(page, /@click="openReport\(r\.id\)"/);
    assert.doesNotMatch(composable, /onMounted|watch\(/);
    assert.match(page, /Choose a report to read it here\./);
});

test('the open report is read only: every action stays on the report page, one press away', () => {
    assert.doesNotMatch(
        panel,
        /router\.|useForm|\.post\(|@submit|<form|<Input|<Textarea/,
    );
    // Demo port: the link to the full report is in the page's Status card (right column), a grey pill beside the one filled
    // "Report an incident" button.
    assert.match(page, /`\/hr\/incidents\/\$\{incidents\.open\.id\}`/);
    assert.match(page, />Open the full report</);
    assert.match(page, /:class="ghost"/);
    assert.match(page, /data-test="incident-new"/);
});

test('rows are buttons with a pressed state and a name that says what they open', () => {
    assert.match(page, /:aria-pressed="incidents\.open\?\.id === r\.id"/);
    assert.match(
        page,
        /Open \$\{r\.categoryLabel\} report from \$\{r\.occurredAt\}/,
    );
});
