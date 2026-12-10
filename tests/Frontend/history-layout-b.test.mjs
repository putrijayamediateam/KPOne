import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 21 (owner, 8 Dec 2026): the past visit in layout B with the blue of layout C.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Clinical/HistoryShow.vue',
        import.meta.url,
    ),
    'utf8',
);

test('one title, a blue summary strip, vitals as chips, note and diagnoses side by side', () => {
    assert.equal(page.match(/Previous consultation/g).length, 1);
    assert.doesNotMatch(page, /Historical clinical record/);
    assert.match(
        page,
        /bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.16\)[^"]*"\s*data-testid="history-summary"/,
    );
    assert.match(
        page,
        /dark:bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.30\)/,
    );
    assert.match(page, /data-testid="history-vitals"/);
    assert.match(page, /\{ label: 'BMI', value: display\(v\.bmi\) \}/);
    assert.match(page, /<div class="grid items-start gap-4 lg:grid-cols-2">/);
    assert.match(
        page,
        /bg-primary px-2 py-0\.5 text-xs font-semibold text-primary-foreground"\s*>Primary/,
    );
});

test('no dead invoice button, no second back button, no who-can-open note, no outlined cards or code font', () => {
    assert.doesNotMatch(page, /Open invoice for this visit/);
    assert.doesNotMatch(page, /No invoice link/);
    assert.doesNotMatch(page, /Only a Resident Doctor/);
    assert.doesNotMatch(page, /About this page/);
    assert.equal(page.match(/<BackLink\b/g).length, 1);
    assert.doesNotMatch(page, /rounded-\[14px\] border/);
    assert.doesNotMatch(page, /font-mono/);
    assert.match(page, /historical\.encounter\.clinicalNote/);
});

test('the date of birth shows in the app date style, not as 1991-03-14', () => {
    assert.match(page, /formatDate\(historical\.patient\.dateOfBirth\)/);
});
