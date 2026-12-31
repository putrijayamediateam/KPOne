// Clinician credentials beside the register (owner, 28 Dec 2026, HR prototype idea 11): the Credentials header with its two
// tabs, one table with pills, and a clinician's pop-up with the form and the change history. Replaces layout B of 9 Dec.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/ClinicianCredentials/Index.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('Clinician credentials sits under Credentials', () => {
    assert.match(
        flat,
        /<HrHubTabs hub="people" current="clinician-credentials" \/>/,
    );
    assert.match(flat, /Not an automated MMC or APC check\./);
    assert.doesNotMatch(page, /HelpfulInfo/);
});

test('the counts are pills over one table and the whole row opens the clinician', () => {
    assert.match(flat, /<PolicyTabs[^>]*v-model="listFilter"/);
    assert.match(flat, /v-for="clinician in shownClinicians"/);
    assert.match(
        flat,
        /data-testid="clinician-row" @click="choose\(clinician\)"/,
    );
});

test('the pop-up holds the form for a reviewable clinician, the facts otherwise, and the history', () => {
    assert.match(flat, /<form v-if="subject" id="credential-form"/);
    assert.match(flat, /<Input id="professional-name"/);
    assert.match(flat, /<Input id="mmc-number"/);
    assert.match(
        flat,
        /These are your own credentials\. Another Director must verify them\./,
    );
    assert.match(flat, /v-for="entry in selected\.history"/);
});
