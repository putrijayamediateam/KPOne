import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 14 (owner, 7 Dec 2026): Merge requests uses layout B, two panes: the requests on the left, the chosen
// one on the right with the two records side by side, the checks, then the decision.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Patient/MergeRequests.vue',
        import.meta.url,
    ),
    'utf8',
);
const loose = page.replace(/\s+/g, ' ');

test('two panes: a request list on the left and the chosen request on the right', () => {
    assert.match(loose, /md:grid-cols-\[280px_minmax\(0,1fr\)\]/);
    assert.match(loose, /v-for="row in list"/);
    assert.match(loose, /@click="selectedId = row\.publicId"/);
    // A decided request leaves the list, so the choice falls back to the first one left.
    assert.match(
        loose,
        /list\.value\.find\(\(row\) => row\.publicId === selectedId\.value\) \?\? list\.value\[0\] \?\? null/,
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

    assert.match(loose, /\{\{ row\.same \? 'Same' : 'Differs' \}\}/);
    assert.doesNotMatch(page, /mobilePhone|normalized_value|normalizedValue/);
});

test('the checks show before Approve, and Approve waits while a block is listed', () => {
    assert.match(loose, /v-for="blocker in blockers"/);
    assert.match(loose, /Ready to approve: no blocks found/);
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
    // Escape closes the popup only when the confirm dialog is not open.
    assert.match(page, /!event\.defaultPrevented && !pending\.value/);
});

test('plain labels and the shared date format', () => {
    assert.doesNotMatch(page, /uppercase/);
    assert.doesNotMatch(page, /new Intl\.DateTimeFormat/);
    assert.match(
        page,
        /import \{ formatDate, formatDateTime \} from '@\/lib\/presentation';/,
    );
});

test('the last visit time from the database is read as UTC before it is shown', () => {
    assert.match(page, /\? iso : `\$\{iso\}Z`/);
    assert.match(page, /formatDate\(databaseTime\(summary\.lastVisitAt\)\)/);
});
