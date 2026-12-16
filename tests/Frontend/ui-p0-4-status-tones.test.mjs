import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

// UI-P0-4 (UI consistency audit 15 Dec 2026, items B-01 and B-02): Panel claim statuses arrive as the server's
// labels and must get a colour and keep their wording; the Patient directory uses the shared queue colours.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const js = ts.transpileModule(read('resources/js/lib/presentation.ts'), {
    compilerOptions: { target: ts.ScriptTarget.ES2022 },
}).outputText;
const { formatStatusLabel, statusTone } = runInNewContext(
    `${js.replaceAll('export ', '')}\n({ formatStatusLabel, statusTone })`,
    {},
);

test('every Panel claim label the server sends gets a tone and keeps its words', () => {
    const expected = {
        Prepared: 'neutral',
        'Prepared (not yet submitted)': 'neutral',
        Submitted: 'neutral',
        'Panel query': 'warning',
        Accepted: 'success',
        'Accepted, unpaid': 'success',
        'Partially accepted': 'warning',
        'Partially accepted, unpaid': 'warning',
        'Partially paid': 'warning',
        Paid: 'success',
        Rejected: 'danger',
        Cancelled: 'danger',
    };

    for (const [label, tone] of Object.entries(expected)) {
        assert.equal(statusTone(label), tone, label);
        assert.equal(formatStatusLabel(label), label, label);
    }
});

test('spaces, hyphens and underscores name the same status', () => {
    for (const form of [
        'partially_paid',
        'partially-paid',
        'Partially paid',
        ' PARTIALLY PAID ',
    ]) {
        assert.equal(statusTone(form), 'warning', form);
    }

    assert.equal(formatStatusLabel('partially_paid'), 'Partially Paid');
    assert.equal(formatStatusLabel('in_progress'), 'In Progress');
    assert.equal(statusTone('waiting'), 'warning');
    assert.equal(statusTone('serving'), 'accent');
});

test('the Patient directory no longer swaps the waiting and serving colours', () => {
    const page = read('resources/js/pages/Patient/Index.vue');
    const badge = page.match(
        /<StatusBadge\s+:status="patient\.status"[\s\S]*?\/>/,
    );
    assert.ok(badge);
    assert.doesNotMatch(badge[0], /:tone=/);
});
