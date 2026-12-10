// Page review, page 89 (owner, 9 Dec 2026): Credentials in layout C, under the People hub.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/HR/Credentials.vue');
const composable = read('resources/js/composables/hr/useCredentialsPage.ts');
const flat = page.replace(/\s+/g, ' ');

test('a visible title with the People hub tabs and the warning chip; sections as pills with a blue waiting count', () => {
    assert.match(flat, /<PageHeader eyebrow="Human Capital"/);
    assert.match(
        flat,
        /<template v-if="tabs\.length > 1" #actions> <nav aria-label="Credential sections"/,
    );
    assert.match(flat, /<HrHubTabs hub="people" current="credentials" \/>/);
    assert.match(flat, /Warnings only · nothing here stops clinical work/);
    assert.match(
        page,
        /rounded-full bg-primary px-1\.5 py-px text-\[11px\] font-semibold tabular-nums text-primary-foreground/,
    );
    assert.match(flat, /v-if="t\.count !== null"/);
    assert.doesNotMatch(composable, /Register \(\$\{/);
    assert.match(composable, /props\.credentials\.register\.summary\.waiting/);
});

test('register: status pills with counts and a branch choice above the list, no filter rail; the person and Waiting for check beside it', () => {
    assert.doesNotMatch(page, /data-test="register-rail"/);
    assert.match(page, /data-test="register-pills"/);
    assert.match(flat, /v-for="opt in railStatus"/);
    assert.match(
        flat,
        /id="register-branch"[\s\S]*?@update:model-value="applyFilters"/,
    );
    assert.match(page, /lg:grid-cols-\[minmax\(0,1fr\)_20rem\]/);
    assert.match(page, /max-lg:order-first/);
    assert.match(
        flat,
        /data-test="register-detail"[\s\S]*data-test="register-waiting"/,
    );
    assert.match(page, /linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/);
});

test('register: the whole row picks the person', () => {
    assert.match(
        flat,
        /class="group cursor-pointer" data-test="register-row" @click=" selectedRowId = row\.id "/,
    );
    assert.doesNotMatch(page, /data-test="enter-record"/);
});

test('credential types: a list with helpful info; Add a credential type opens a sheet that closes on save', () => {
    assert.match(page, /data-test="add-type-open"/);
    assert.match(flat, /<Sheet v-model:open="addOpen">/);
    assert.match(
        flat,
        /@submit\.prevent=" ?addType\(\(\) => \(addOpen = false\)\) ?"/,
    );
    assert.match(composable, /const addType = \(onSaved\?: \(\) => void\)/);
    assert.match(composable, /onSaved\?\.\(\);/);
    assert.match(flat, /<HelpfulInfo about="The credentials each role needs\./);
});

test('Waiting for check in fewer words: the dates, what it replaces, Details for the body and reference, and who entered it', () => {
    assert.match(
        flat,
        /data-test="waiting-new" ?> \{\{ recordSpan\(w\.new, w\) \}\}/,
    );
    assert.match(flat, /Replaces \{\{ recordSpan\(w\.recorded, w\) \}\}/);
    assert.match(
        flat,
        /<summary class="cursor-pointer"> ?Details ?<\/summary>/,
    );
    assert.match(
        flat,
        />By \{\{ w\.enteredBy \}\}, \{\{ dateLabel\(w\.enteredAt\) \}\}/,
    );
    assert.doesNotMatch(flat, /Recorded now/);
});

test('smooth sections: the pill follows the click at once and the page keeps its state, so nothing is drawn again', () => {
    assert.match(composable, /shownTab\.value = String\(value\);/);
    assert.match(
        composable,
        /\{ tab: value \},\s+\{ preserveScroll: true, preserveState: true \}/,
    );
    assert.match(
        flat,
        /:aria-current=" ?shownTab === t\.value \? 'page' : undefined ?"/,
    );
    assert.match(page, /transition-colors duration-150 group-hover:bg-muted/);
});
