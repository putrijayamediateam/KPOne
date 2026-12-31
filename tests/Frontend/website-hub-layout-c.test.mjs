import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

// Page review (owner, 8 Dec 2026): the Website hub is seven page tabs; releases are a separate pair behind a header button.
test('the Website hub is one sliding-pill page-tabs bar with seven tabs and no Releases tab', () => {
    const nav = read('resources/js/components/website/WebsiteSectionNav.vue');
    assert.match(nav, /<SlidingPill remember="website" \/>/);
    assert.match(nav, /prefetch/);
    assert.match(nav, /aria-current/);

    for (const label of [
        'Branches',
        'Doctors',
        'Careers',
        'Services',
        'Promotions & FAQs',
        'Little Shield',
        'Media',
    ]) {
        assert.ok(nav.includes(`label: '${label}'`), label);
    }

    assert.doesNotMatch(nav, /\/website\/releases/);
    assert.match(nav, /website\.assets\.manage\.organisation/);

    const button = read(
        'resources/js/components/website/WebsiteReleasesButton.vue',
    );
    assert.match(button, /website\.releases\.prepare\.organisation/);
    const tabs = read('resources/js/components/website/WebsiteReleaseTabs.vue');
    assert.match(tabs, /<SlidingPill remember="website-releases" \/>/);
    assert.match(tabs, /\/website\/releases\/output-plans/);

    for (const name of [
        'Editorial',
        'Services',
        'People',
        'Profiles',
        'LittleShield',
        'Media',
    ]) {
        const page = read(`resources/js/pages/Website/${name}.vue`);
        assert.match(page, /<WebsiteSectionNav/, name);
        assert.match(page, /<BackLink/, name);
        assert.doesNotMatch(page, />Clinic Management<\/Link/, name);
    }
});

test('page 130: the shared draft top, rules in Preview and history, no duplicate back link or internal slug', () => {
    const page = read('resources/js/pages/Website/Editorial.vue');
    // Settings rebuild (owner, 31 Dec 2026): one shared top and list for every website draft.
    assert.match(page, /<DraftTop/);
    assert.match(page, /<DraftList/);
    assert.match(page, /label: 'Content rules'/);
    assert.match(page, /variant="pill"/);
    assert.doesNotMatch(page, /Back to list/);
    assert.doesNotMatch(page, /Internal slug/);
    assert.doesNotMatch(page, /Apply filters/);
    const preview = read(
        'resources/js/components/website/EditorialDraftPreview.vue',
    );
    assert.match(preview, /formatDate\(String\(revision\.content\[key\]\)\)/);
});

test('page 131 (layout C): the same frame as page 130, search-engine fields in their own section', () => {
    const page = read('resources/js/pages/Website/Services.vue');
    assert.match(page, /<DraftTop/);
    assert.match(page, /label: 'Search engines'/);
    assert.match(page, /Choose a category/);
    assert.doesNotMatch(page, /Not selected · incomplete draft/);
    assert.doesNotMatch(
        page,
        /Back to list|Internal slug|Apply filters|Version \{\{/,
    );
    const preview = read(
        'resources/js/components/website/ServiceDraftPreview.vue',
    );
    assert.match(preview, /On search engines/);
    assert.doesNotMatch(preview, /capitalize/);
});

test('page 132 (layout C): branch profile grouped into sections, full day names and readable times in the preview', () => {
    const page = read('resources/js/pages/Website/Profiles.vue');
    assert.match(page, /<DraftTop/);
    assert.match(page, /label: 'Getting there'/);
    assert.match(page, /on-word="Open"/);
    assert.match(page, /First copy from branch details, not checked yet/);
    assert.doesNotMatch(page, /unreviewed seed|\(max \{\{/);
    const preview = read('resources/js/pages/Website/DraftPreview.vue');
    assert.match(preview, /dayName\[day\]/);
    assert.doesNotMatch(preview, /uppercase|convenience copy/);
});

test('page 133 (layout C): doctors and careers share the page 130 frame with plain field names and a card preview', () => {
    const page = read('resources/js/pages/Website/People.vue');
    assert.match(page, /<DraftTop/);
    assert.match(page, /label: 'Registration and consent'/);
    assert.match(page, /label: 'How to apply'/);
    assert.match(page, /Application link \(HTTPS\)/);
    assert.match(page, /Accepting applications/);
    assert.doesNotMatch(
        page,
        /Back to list|Internal slug|internal slug|Apply filters|Version \{\{|This FAQ links/,
    );
});

test('page 134 (layout C): Little Shield grouped into sections with small order buttons and a tidy preview', () => {
    const page = read('resources/js/pages/Website/LittleShield.vue');
    assert.match(page, /<DraftTop/);
    assert.match(page, /label: 'Programme'/);
    assert.match(page, /<span class="sr-only"\s*>Move up<\/span/);
    assert.doesNotMatch(page, /\(max \{\{/);
    const preview = read(
        'resources/js/components/website/LittleShieldDraftPreview.vue',
    );
    assert.doesNotMatch(preview, /—/);
});

test('page 135 (layout C): media asks before retiring, blue count badges, upload in a pop-up', () => {
    const page = read('resources/js/pages/Website/Media.vue');
    assert.match(page, /<HrFormDialog[\s\S]*title="Upload image"/);
    assert.match(page, /<OperationalConfirmDialog/);
    assert.match(page, /title="Retire this image\?"/);
    assert.match(page, /@click="retireTarget = asset"/);
    assert.match(page, /count: count\('retired'\)/);
    assert.match(page, /variant="pill"/);
    assert.doesNotMatch(page, /\(required, max 200\)/);
});

test('page 136 (layout C): a releases table, plain change names, one fold per item, the decision in a pop-up', () => {
    const page = read('resources/js/pages/Website/Releases.vue');
    assert.match(page, /aria-label="Saved releases"/);
    assert.match(page, /'Review release'/);
    // The evidence hash stays readable.
    assert.match(page, /Manifest SHA-256: \{\{ page\.detail\.hash \}\}/);
    assert.match(page, /mediaAdded: 'Pictures added'/);
    assert.match(page, /v-for="group in groups"/);
    assert.match(page, /\{\{ form\.reason\.length \}\}\/300/);
    assert.doesNotMatch(page, /\{\{ key \}\}: \{\{ message \}\}/);
    assert.doesNotMatch(page, /<strong>\{\{ category \}\}:/);
});

test('page 137 (layout C): an output plans table, section pills, a ready checklist and plain frozen settings', () => {
    const page = read('resources/js/pages/Website/OutputPlans.vue');
    assert.match(page, /data-test="output-plan-top-card"/);
    assert.match(page, /aria-label="Saved output plans"/);
    assert.match(page, /label="Plan sections"/);
    assert.match(page, /variant="pill"/);
    assert.match(page, /v-for="item in checklist"/);
    assert.match(page, /Fill empty ones from names/);
    assert.match(page, /\{\{ form\.reason\.length \}\}\/300/);
    assert.doesNotMatch(page, /\{\{ key \}\}: \{\{ error \}\}/);
    assert.doesNotMatch(page, /hreflang|HTTPS host only, max 100/);
});
