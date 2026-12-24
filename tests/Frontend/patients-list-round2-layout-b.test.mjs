import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Rebuild page 7 (owner, 22 Dec 2026): the prototype's Patients page. A left pane with the search box, "Search by" and
// "Sort", "+ Create patient" and the list; the chosen record on the right. Replaces round 2's dark island, search pills
// and today's strip (owner, 9 Dec 2026).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Patient/Index.vue');
const pane = read('resources/js/components/patient/PatientDirectoryPane.vue');
const frame = read('resources/js/components/patient/PatientsFrame.vue');

test('the Patients header holds the Front desk pills and the Patient directory and Merge requests tabs', () => {
    assert.match(page, /<PatientsFrame\s+active="dir"/);
    assert.match(
        frame,
        /props\.canSeeMergeRequests[\s\S]*?href: '\/patient-merges'/,
    );
    assert.doesNotMatch(page, /data-testid="patients-island"/);
});

test('the search box comes first, then Search type and Sort, then Create patient for those who may', () => {
    assert.ok(
        pane.indexOf('placeholder="Search name, IC or phone"') <
            pane.indexOf('label="Search type"'),
    );
    assert.ok(
        pane.indexOf('label="Search type"') <
            pane.indexOf('href="/patients/create"'),
    );
    assert.match(pane, /v-if="canCreate"\s+href="\/patients\/create"/);
});

test('the list shows recent patients of the branch until a search runs, and the page is full width', () => {
    assert.match(pane, /results\.value \?\? props\.recent \?\? \[\]/);
    assert.match(pane, /data-testid="patient-directory-row"/);
    assert.doesNotMatch(page, /<aside/);
    assert.doesNotMatch(page, /border-dashed/);
});
