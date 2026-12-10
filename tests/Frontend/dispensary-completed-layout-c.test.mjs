// Page review 29 (owner, 8 Dec 2026, "Build C"): Completed dispensing gets a blue top card with the patient, the
// completed time, Continue to Billing and three counts; soft cards with no outlines; a returned-of-given bar per line.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Dispensary/Completed.vue');
const section = read(
    'resources/js/pages/Dispensary/Partials/MedicineReturnsSection.vue',
);
const template = page.slice(page.indexOf('<template>'));

test('the top card is the blue gradient and holds the patient, the time and Billing', () => {
    const hero = template.slice(
        template.indexOf('data-testid="dispensary-completed-status"') - 400,
        template.indexOf('data-testid="completed-counts"'),
    );
    assert.match(hero, /bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);
    assert.match(
        hero,
        /dark:bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.30\)/,
    );
    assert.match(hero, /\{\{ dispensary\.patient\.name \}\}/);
    assert.match(hero, /Completed \{\{ dispensary\.completedAt \}\}/);
    assert.match(hero, /<Button v-if="dispensary\.billingUrl" as-child/);
});

test('the three counts come from the returns panel and only waiting checks turn amber', () => {
    assert.match(page, /label: 'returns recorded'/);
    assert.match(page, /label: 'waiting for a check'/);
    assert.match(
        page,
        /\.filter\(\(row\) => row\.status === 'waiting_check'\)/,
    );
    assert.match(page, /warn: waiting > 0/);
    assert.match(
        template,
        /<dl\s+v-if="returns"[\s\S]*?data-testid="completed-counts"/,
    );
    assert.match(
        template,
        /tile\.warn\s+\? 'bg-warning-wash text-warning-strong'/,
    );
});

test('cards are soft with no outlines', () => {
    assert.doesNotMatch(template, /rounded-xl border bg-card/);
    assert.match(
        template,
        /class="mt-0! rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white\/5"/,
    );
    assert.match(
        section,
        /class="grid gap-4 rounded-xl bg-muted\/50 p-4 lg:grid-cols-/,
    );
});

test('labels print from one side card, the check help folds away, Registration stays outline', () => {
    assert.match(
        template,
        /data-testid="completed-labels-card"[\s\S]*?Print current labels/,
    );
    assert.match(
        template,
        /<details[\s\S]*?data-testid="return-check-explainer"/,
    );
    assert.match(
        template,
        /<Link href="\/registration">Return to Registration<\/Link>/,
    );
    // The doctor (view only) still gets View labels in the side column.
    assert.doesNotMatch(template, /<aside\s+v-if="!dispensary\.viewOnly"/);
});

test('each returns line shows how much came back, capped at 100 and safe at zero', () => {
    assert.match(section, /data-testid="return-progress"/);
    assert.match(
        section,
        /:style="\{ width: `\$\{returnedShare\(line\)\}%` \}"/,
    );
    assert.match(section, /Math\.min\(\s*100,/);
    assert.match(section, /given > 0/);
});

test('fewer words (owner, 8 Dec 2026): counts once, one counts line per medicine, who and when folded', () => {
    assert.doesNotMatch(
        template,
        /Read-only\. It can't go back to the doctor\./,
    );
    assert.doesNotMatch(section, /countsLine/);
    assert.doesNotMatch(
        section,
        /Nothing goes back into stock until someone else checks/,
    );
    assert.match(section, /data-testid="return-line-counts"/);
    assert.match(
        section,
        /given · \{\{ line\.returned \}\} \{\{ line\.unit \}\} back ·/,
    );
    assert.match(
        section,
        /<details\s+class="group text-muted-foreground"\s*>[\s\S]*?Who and when[\s\S]*?Recorded by \{\{ row\.recordedBy \}\}/,
    );
    assert.doesNotMatch(
        section,
        /tracking-wide text-muted-foreground uppercase/,
    );
    assert.match(template, /Reprints are marked REPRINT and logged\./);
});
