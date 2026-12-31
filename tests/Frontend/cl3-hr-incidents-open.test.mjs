import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const page = read('resources/js/pages/HR/Incidents.vue');
const composable = read('resources/js/composables/hr/useIncidentsPage.ts');

// Rebuild page 15 (29 Dec 2026): a report opens in a pop-up over the list, no longer in a pane beside it.
test('choosing a row asks the server for that one report; nothing opens by itself', () => {
    // A manager's open is recorded by the server, so the page never opens a report on load.
    assert.match(composable, /const openReport = \(id: string\) =>/);
    assert.match(composable, /open: id/);
    assert.match(composable, /only: \['incidents'\]/);
    assert.match(page, /openReport\(r\.id\)/);
    assert.doesNotMatch(composable, /onMounted|watch\(/);
});

test('the pop-up is the full report, with every action of the report page', () => {
    assert.match(page, /import\('@\/pages\/HR\/Incident\.vue'\)/);
    assert.match(
        page,
        /<Incident\s+v-if="incidents\.open"[\s\S]{0,120}in-list/,
    );
    assert.match(page, /data-test="incident-new"/);
});
