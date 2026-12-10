// Page 91 Letters, layout B (owner, 9 Dec 2026): Notices hub header, status pills over the issued list, the chosen
// letter in a blue card, issuing (form, server preview, Issue letter) in a sheet, whole rows and smooth section tabs.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/HR/Letters.vue');
const composable = read('resources/js/composables/hr/useLettersPage.ts');
const flat = page.replace(/\s+/g, ' ');

test('Letters sits in the Notices hub header like Messages', () => {
    assert.match(
        flat,
        /<PageHeader eyebrow="Human Capital" title="Letters" class="max-lg:contents" ?>/,
    );
    assert.match(flat, /<HrHubTabs hub="notices" current="letters" \/>/);
    assert.match(
        flat,
        /flex min-w-0 flex-1 flex-col gap-4 pt-4 pb-5 text-\[14px\] leading-\[1\.45\]/,
    );
    assert.match(flat, /<template v-if="tabs.length > 1" #actions>/);
    assert.match(flat, /<SlidingPill remember="hr-letters-tabs" \/>/);
});

test('section tabs move on the click and keep the page state', () => {
    assert.match(flat, /:aria-pressed="shownTab === t.value"/);
    assert.match(composable, /shownTab\.value = String\(value\)/);
    assert.match(composable, /preserveScroll: true, preserveState: true/);
});

test('the issued list has short status pills with blue counts and the chosen letter is a blue card', () => {
    assert.match(flat, /data-test="issued-filter"/);
    assert.match(page, /\['waiting', 'Waiting'\]/);
    assert.match(page, /\['closed', 'Void'\]/);
    assert.match(flat, /<span :class="pillBadge">\{\{ f.count \}\}<\/span>/);
    assert.match(flat, /v-for="m in shownIssued"/);
    assert.match(flat, /lg:grid-cols-\[20rem_minmax\(0,1fr\)\]/);
    assert.match(
        flat,
        /:class="\[blueCard, 'flex min-w-0 flex-col gap-4 p-5'\]"/,
    );
    assert.match(flat, /Open to print<\/Link/);
    assert.doesNotMatch(flat, /Selected: \{\{/);
});

test('issuing happens in one sheet that closes after an issue', () => {
    assert.match(flat, /<Sheet v-model:open="issue.open">/);
    assert.match(flat, /data-test="issue-letter-sheet"/);
    assert.match(flat, /data-test="letter-issue-open" @click="startIssue\(\)"/);
    assert.match(flat, /@click="startIssue\(letter\)"/);
    assert.match(composable, /startIssue\(\);\s*issue\.open = false;/);
    assert.doesNotMatch(flat, /letter-issue-save-phone/);
});

test('my letters and template rows work from anywhere in the row; dark text follows the theme', () => {
    assert.match(flat, /@click="openRow\(\$event, letterUrl\(letter.id\)\)"/);
    assert.match(
        flat,
        /template.retired \? null : \(\) => startTemplate\(template\)/,
    );
    assert.match(flat, /text-\[#3a3a3c\][^"]*dark:text-foreground/);
    assert.match(flat, /text-\[#1b1b1f\][^"]*dark:text-foreground/);
});

test('the chosen template row uses row-chosen and a semibold name (owner option 2, 9 Dec 2026)', () => {
    const src = readFileSync(
        new URL('../../resources/js/pages/HR/Letters.vue', import.meta.url),
        'utf8',
    );
    assert.match(src, /on \? 'row-chosen' : 'hover:bg-muted\/60'/);
    assert.match(src, /templateRow\(t\)\s*\?\s*'font-semibold'/);
    assert.doesNotMatch(src, /inset_3px_0_0_#007aff/);
    assert.match(
        src,
        /selectedIssuedList\[0\]\?\.id === m\.id\s*\? 'row-chosen'/,
    );
});
