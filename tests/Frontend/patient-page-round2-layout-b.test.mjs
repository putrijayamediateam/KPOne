import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Rebuild page 7 (owner, 22 Dec 2026): the prototype's patient record. A blue hero with the KP number, the name, the
// two actions and the fact tiles; visit rows open the visit. Replaces round 2's dark island (owner, 9 Dec 2026).
const page = readFileSync(
    new URL('../../resources/js/pages/Patient/Show.vue', import.meta.url),
    'utf8',
);

test("the patient's name heads the blue hero, with Edit details and Register visit", () => {
    assert.match(
        page,
        /<h2 class="text-\[22px\] font-bold">\s*\{\{ patient\.identity\.fullName \}\}\s*<\/h2>/,
    );
    assert.doesNotMatch(page, /data-testid="patient-island"/);
    assert.match(page, /v-if="patient\.can\.update"[\s\S]*?Edit details/);
    assert.match(page, /v-if="canRegisterVisit"[\s\S]*?Register visit/);
});

test('the hero tiles carry the facts; no summary chips', () => {
    assert.doesNotMatch(page, /summaryChips/);

    for (const tile of [
        'Phone',
        'Allergies',
        'Emergency contact',
        'Last visit',
        'Visits this year',
        'Pay later owed',
    ]) {
        assert.ok(page.includes(`'${tile}'`), tile);
    }
});

test('each visit row opens the visit', () => {
    assert.match(
        page,
        /v-for="v in visitLines \?\? \[\]"[\s\S]{0,120}:href="`\/visits\/\$\{v\.visitNumber\}`"/,
    );
});
