import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// CAT-5 (B.E.R.N.I.S.S for the owner, 2026-11-06): settings screens tidy-up, with Daniel's design review pinned.
// Layout, labels and accessibility only.

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
// Whitespace is collapsed so the checks do not depend on how Prettier wraps the markup.
const templateOf = (source) =>
    source.slice(source.indexOf('<template>')).replace(/\s+/g, ' ');
const business = read('resources/js/pages/BusinessDetails/Index.vue');
const businessTemplate = templateOf(business);
const medicine = templateOf(
    read('resources/js/pages/InventoryServicesSettings/MedicineDetails.vue'),
);
const presets = templateOf(
    read('resources/js/pages/ConsultationSettings/Index.vue'),
);

// Rebuild page 12 (owner, 22 Dec 2026): the prototype's Settings header and one Business details pop-up with boxes.
test('Business details uses the Settings header, with the View only badge beside the clinic name', () => {
    assert.match(businessTemplate, /<SettingsFrame current="business" \/>/);
    assert.doesNotMatch(businessTemplate, /<PageHeader|<h1/);
    assert.match(
        businessTemplate,
        /<StatusBadge\s+v-if="!canEdit"\s+class="ml-auto"\s+status="view_only"\s+label="View only"\s+tone="neutral"/,
    );
    assert.match(businessTemplate, /<PageFrame width="default">/);
    assert.doesNotMatch(businessTemplate, /max-w-\[1440px\]/);
});

test('Business details fields use the shared components, and every starred field is required for screen readers', () => {
    assert.doesNotMatch(business, /biz-input|biz-label/);
    assert.doesNotMatch(businessTemplate, /<input(?![^>]*type="file")/);
    assert.doesNotMatch(businessTemplate, /<select|<textarea/);
    assert.match(
        business,
        /key: 'clinic_name', label: 'Clinic name', max: 200, required: true/,
    );
    assert.match(
        business,
        /key: 'legal_name', label: 'Legal name', max: 200, required: true/,
    );
    assert.match(
        businessTemplate,
        /:aria-required="\s*field\.required \? 'true' : undefined\s*"/,
    );
    // The "*" is visual only; screen readers get aria-required instead.
    assert.match(
        businessTemplate,
        /<template v-if="field\.required"> \*<\/template >/,
    );
    assert.match(
        businessTemplate,
        /id="registration_type" v-model="form\.registration_type" :disabled="\s*!canEdit \|\| form\.processing \|\| blocked\s*"/,
    );
    assert.match(
        business,
        /\[data-slot='select-trigger'\]:disabled\) \{\s*color: var\(--foreground\);\s*opacity: 1;/,
    );
    assert.match(
        businessTemplate,
        /<OperationalSelect\s+v-if="field\.key === 'registration_type'"\s+id="registration_type"[\s\S]*labelledby="registration_type-label"/,
    );
    assert.match(businessTemplate, /<Textarea\s+id="footer_text"/);
    // Phones: one column, two from 640 px.
    assert.match(
        businessTemplate,
        /grid-cols-1 gap-x-2\.5 gap-y-3 disabled:opacity-100 sm:grid-cols-2/,
    );
});

// Settings rebuild (owner, 31 Dec 2026): one short table at every width, one Edit per row, Archive in the pop-up.
for (const [name, page, head] of [
    ['Prescribing Options', medicine, '\\{\\{ title \\}\\}'],
    ['Preset diagnoses', presets, 'Diagnosis'],
]) {
    test(`${name}: one table that fits a phone, with a status word`, () => {
        assert.match(page, new RegExp(`<th>${head}</th>`));
        assert.match(page, /<th>Status<\/th>/);
        assert.match(page, /<span class="sr-only">Actions<\/span>/);
        assert.match(page, /<StatusBadge/);
        assert.match(page, /'Archived'/);
        assert.match(page, /'Active'/);
        assert.doesNotMatch(page, /bg-emerald-500|overflow-x-auto/);
    });

    test(`${name}: a row has one Edit button that names its row; Archive or Restore sits in the pop-up`, () => {
        assert.match(
            page,
            />Edit<span class="sr-only">\s*\{\{ (preset\.name|option\.label) \}\}/,
        );
        assert.match(
            page,
            /class="form-more"[\s\S]*selected\.active \? 'Archive' : 'Restore'/,
        );
        assert.doesNotMatch(page, /Ellipsis|•••/);
    });

    test(`${name}: the search is named and 44 px tall on a phone`, () => {
        assert.match(page, /<OperationalTabs/);
        assert.match(page, /class="h-11 w-full [^"]*lg:h-10"/);
    });
}

test('Daniel (CAT-5 review): empty states name the tab and the next step; wording and search names', () => {
    const source = read(
        'resources/js/pages/InventoryServicesSettings/MedicineDetails.vue',
    );
    assert.match(source, /`No \$\{plural\.value\} yet`/);
    assert.match(
        read('resources/js/pages/ConsultationSettings/Index.vue'),
        /'No preset diagnoses yet'/,
    );

    for (const page of [medicine, presets]) {
        assert.doesNotMatch(page, /No options found|No preset diagnoses found/);
    }

    assert.doesNotMatch(medicine, /Setup your|Search options/);
    assert.match(medicine, /:aria-label="`Search \$\{plural\}`"/);
    assert.match(presets, /:aria-label="'Search diagnoses'"/);
});
