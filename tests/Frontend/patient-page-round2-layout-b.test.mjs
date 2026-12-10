import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Redesign round 2 (owner, 9 Dec 2026, layout B): the Patient page gets the name as its title, a dark island with the
// visit summary and the two actions, and visit rows that open the visit.
const page = readFileSync(
    new URL('../../resources/js/pages/Patient/Show.vue', import.meta.url),
    'utf8',
);

test("the patient's name is the title and a dark island ends the title row", () => {
    const header = page.slice(
        page.indexOf('<header'),
        page.indexOf('</header>'),
    );
    const island = header.slice(header.indexOf('data-testid="patient-island"'));

    assert.match(
        header,
        /<h1[^>]*>\s*\{\{ patient\.identity\.fullName \}\}\s*<\/h1>/,
    );
    assert.match(
        island,
        /ml-auto[^"]*rounded-\[26px\] bg-\[#1c1c1e\][^"]*dark:bg-\[#2c2c2e\]/,
    );
    assert.match(island, /\{\{ visitSummary \}\}/);
    assert.match(island, /v-if="patient\.can\.update"[\s\S]*Edit details/);
    assert.match(island, /v-if="canRegisterVisit"[\s\S]*Register visit/);
});

test('the summary chips leave the card; one Patient since line stays', () => {
    assert.doesNotMatch(page, /summaryChips/);
    assert.match(page, /`Patient since \$\{/);
    assert.match(
        page,
        /`\$\{count\} · last \$\{formatDate\(list\[0\]\.registeredAt\)\}`/,
    );
});

test('each visit row opens the visit', () => {
    assert.match(
        page,
        /v-for="visit in visits"[\s\S]{0,400}<Link\s+:href="`\/visits\/\$\{visit\.visitNumber\}`"/,
    );
});
