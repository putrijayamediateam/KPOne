// Owner, 9 Dec 2026: Memos and SOPs use the same Notices hub header as Letters and Messages, so the hub tabs stay in
// one place and the section pills slide on the click (the page keeps its state while the server answers).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');

for (const [name, current, title] of [
    ['Memos', 'memos', 'Memos'],
    ['Sops', 'sops', 'SOPs'],
]) {
    const page = read(`resources/js/pages/HR/${name}.vue`).replace(/\s+/g, ' ');
    const composable = read(`resources/js/composables/hr/use${name}Page.ts`);

    // HR rebuild (owner, 31 Dec 2026): the page header and dark blue summary of Conduct, with smooth section tabs.
    test(`${title} sits in the Notices hub header with smooth section tabs`, () => {
        assert.match(
            page,
            new RegExp(
                `<ConductHead title="${title}" hub="notices" current="${current}">`,
            ),
        );
        assert.match(page, /<ConductHero v-bind="summary" \/>/);
        assert.match(
            page,
            /v-if="tabs.length > 1" :model-value="shownTab" :options="tabs"/,
        );
        assert.match(composable, /shownTab\.value = String\(value\)/);
        assert.match(composable, /preserveScroll: true, preserveState: true/);
        assert.doesNotMatch(page, /<Sheet/);
    });
}

test('memo text follows the theme in dark mode', () => {
    const memos = read('resources/js/pages/HR/Memos.vue');
    assert.equal(
        (memos.match(/text-\[#3a3a3c\](?! dark:text-foreground)/g) ?? [])
            .length,
        0,
    );
});

test('Letters and Messages: below 1024 px the hub tabs come before the section pills', () => {
    for (const name of ['Letters', 'Messages']) {
        const page = read(`resources/js/pages/HR/${name}.vue`).replace(
            /\s+/g,
            ' ',
        );
        assert.match(page, /max-lg:\[&>header>\.kp-control-group\]:order-2/);
        assert.match(page, /class="max-lg:contents"/);
        assert.match(
            page,
            /<\/PageHeader> <div class="max-lg:order-1"> <HrHubTabs hub="notices"/,
        );
    }
});
