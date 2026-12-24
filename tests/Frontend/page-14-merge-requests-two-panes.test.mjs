import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Rebuild page 7 (owner, 22 Dec 2026): Merge requests is a tab of the Patients page, like the prototype. Two cards,
// "Merge requests" (waiting) and "Recent decisions"; Compare opens the two records side by side in a pop-up with the
// checks and the decision. Replaces page review 14's two panes (owner, 7 Dec 2026).
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Patient/MergeRequests.vue',
        import.meta.url,
    ),
    'utf8',
);
const loose = page.replace(/\s+/g, ' ');

test('two cards: waiting requests and recent decisions, under the Patients tabs', () => {
    assert.match(loose, /<PatientsFrame active="merge"/);
    assert.match(loose, /v-for="row in requests\.open"/);
    assert.match(loose, /v-for="row in requests\.recent"/);
    assert.match(
        loose,
        /grid-cols-\[1\.4fr_1\.4fr_1\.6fr_0\.9fr_1\.1fr_0\.7fr\]/,
    );
    assert.match(loose, /grid-cols-\[1\.4fr_1\.4fr_0\.9fr_1\.1fr_0\.9fr\]/);
    assert.match(loose, /@click="openCompare\(row\)"/);
    assert.match(
        loose,
        /Two records of one person become one\. Another person approves\./,
    );
});

test('the two records are compared with the existing masked compare endpoint, no new server data', () => {
    assert.match(page, /'\/merge-compare\?other_patient_number='/);
    assert.match(page, /signal: controller\.signal/);

    for (const label of [
        "'Name'",
        "'Birth date'",
        "'IC / passport'",
        "'Phone'",
        "'Visits'",
    ]) {
        assert.ok(page.includes(label), label);
    }

    assert.match(loose, /row\.same \? 'Same' : 'Differs'/);
    assert.doesNotMatch(page, /mobilePhone|normalized_value|normalizedValue/);
});

test('the checks show before Approve, and Approve waits while a block is listed', () => {
    assert.match(loose, /v-for="blocker in blockers"/);
    assert.match(loose, /Ready to approve<\/span ><b>No blocks found<\/b>/);
    assert.match(loose, /:disabled="blockers\.length > 0"/);
    assert.match(
        loose,
        /nothing is moved: visits, bills, Panel claims and documents stay where they are/,
    );
});

test('decisions go through a KPOne confirm dialog, never the browser confirm box', () => {
    assert.doesNotMatch(page, /confirm\(question\)|window\.confirm/);
    assert.match(loose, /<OperationalConfirmDialog/);
    assert.match(loose, /@confirm="confirmDecision"/);
});

test('plain labels and the shared date format', () => {
    assert.doesNotMatch(page, /uppercase/);
    assert.doesNotMatch(page, /new Intl\.DateTimeFormat/);
    assert.match(page, /import \{ formatDate \} from '@\/lib\/presentation';/);
});

test('the last visit time from the database is read as UTC before it is shown', () => {
    assert.match(page, /\? iso : `\$\{iso\}Z`/);
    assert.match(page, /formatDate\(databaseTime\(summary\.lastVisitAt\)\)/);
});
