// Owner, 9 Dec 2026: Memos and SOPs use the same Notices hub header as Letters and Messages, so the hub tabs stay in
// one place and the section pills slide on the click (the page keeps its state while the server answers).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');

for (const [name, key, current, title] of [
    ['Memos', 'memos', 'memos', 'Memos'],
    ['Sops', 'sops', 'sops', 'SOPs'],
]) {
    const page = read(`resources/js/pages/HR/${name}.vue`).replace(/\s+/g, ' ');
    const composable = read(`resources/js/composables/hr/use${name}Page.ts`);

    test(`${title} sits in the Notices hub header with smooth section tabs`, () => {
        assert.match(
            page,
            /flex min-w-0 flex-1 flex-col pt-4 text-\[14px\] leading-\[1\.45\]/,
        );
        assert.match(
            page,
            new RegExp(
                `<PageHeader eyebrow="Human Capital" title="${title}" class="mx-5">`,
            ),
        );
        assert.match(
            page,
            new RegExp(`<HrHubTabs hub="notices" current="${current}" />`),
        );
        assert.match(page, /<template v-if="tabs.length > 1" #actions>/);
        assert.match(page, /:aria-pressed="shownTab === t.value"/);
        assert.match(composable, /shownTab\.value = String\(value\)/);
        assert.match(composable, /preserveScroll: true, preserveState: true/);

        if (key === 'memos') {
            // Memos layout B (owner, 9 Dec 2026): the form opens only from Write a memo or Replace, in a sheet.
            assert.match(page, /<Sheet v-model:open="form.open">/);

            return;
        }

        // The page stays mounted on a tab switch, so the publish form is readied whenever Manage opens.
        assert.match(
            page,
            new RegExp(
                `watch\\( \\(\\) => props\\.${key}\\.tab, \\(tab\\) => \\{ if \\(tab === 'manage'`,
            ),
        );
        assert.match(page, /\{ immediate: true \}/);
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

test('Notices pages: the branch line sits under the title and the hub tabs follow the header', () => {
    for (const name of ['Memos', 'Sops']) {
        const page = read(`resources/js/pages/HR/${name}.vue`).replace(
            /\s+/g,
            ' ',
        );
        assert.doesNotMatch(
            page,
            /<template #title-extra> <HrHubTabs hub="notices"/,
        );
        assert.match(
            page,
            /<\/PageHeader> <!--[^>]*--> <div class="mx-5( mt-3)?"> <HrHubTabs hub="notices"/,
        );
    }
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
