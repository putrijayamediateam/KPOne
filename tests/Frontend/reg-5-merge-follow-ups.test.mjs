import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// REG-5: the REG-3 follow-ups. Merge notes are plain muted text, never a coloured badge.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const note = read('resources/js/components/patient/MergedFromNote.vue');
// Rebuild page 7 (owner, 22 Dec 2026): the directory rows live in the left pane.
const index = read('resources/js/components/patient/PatientDirectoryPane.vue');
const picker = read('resources/js/pages/Registration/Create.vue');
const show = read('resources/js/pages/Patient/Show.vue');
const problems = read(
    'resources/js/pages/Clinical/Partials/AllergyProblemPanel.vue',
);
const payLater = read('resources/js/pages/Billing/PayLaterCollections.vue');

test('REG-5: search rows and the Registration picker show who was merged in', () => {
    for (const source of [index, picker]) {
        assert.match(
            source,
            /<MergedFromNote\s+:numbers="\s*patient\.mergedFrom \?\? \[\]\s*"/,
        );
    }

    assert.match(
        note,
        /class="block text-xs break-words text-muted-foreground"/,
    );
    assert.match(note, /and \{\{ more \}\} more/);
    assert.match(note, /class="sr-only"/);
    assert.match(note, /class="font-mono whitespace-nowrap"/);
    assert.doesNotMatch(note, /Badge|bg-/);
});

test('REG-5: a merged guardian shows read only and only when the record has none', () => {
    // Rebuild page 7 (owner, 22 Dec 2026): the Guardian contact card names the merged record in its sub line.
    assert.match(show, /v-if="!patient\.guardian && mergedGuardian"/);
    assert.match(show, /From merged record/);
    assert.match(show, /Read-only\./);
    assert.doesNotMatch(
        show.slice(show.indexOf('data-test="merged-guardian"')),
        /<Button|@click/,
    );
});

test('REG-5: merged problems are a separate read-only group with no actions', () => {
    const start = problems.indexOf('data-test="merged-problems"');
    assert.ok(start > 0);
    const group = problems.slice(start, problems.indexOf('</details>', start));
    assert.match(
        group,
        /From merged records \(\{\{ problems\.merged\.length \}\}\)/,
    );
    assert.match(group, /Read-only\. To change one, a doctor records it again/);
    assert.doesNotMatch(group, /<Button|@click|requestConfirmation/);
    // Clinical safety: an active merged condition is never hidden behind "0 active".
    assert.match(problems, /:open="mergedActiveCount > 0"/);
    assert.match(
        problems,
        /This record: \{\{ problems\.active\.length \}\} active[\s\S]*?From merged\s+records:[\s\S]*?'text-foreground'[\s\S]*?\{\{ mergedActiveCount \}\} active/,
    );
    assert.match(problems, /record\.status === 'active'/);
    assert.match(
        problems,
        /Showing the \{\{ problems\.merged\.length \}\}\s+most\s+recent\./,
    );
    assert.match(problems, /:id="mergedHeadingId"/);
});

test('REG-5: pay-later rows note the old KP number of a merged-away record', () => {
    assert.match(payLater, /mergedFrom: string \| null/);
    assert.match(payLater, /<MergedFromNote\s+v-if="row\.mergedFrom"/);
});
