import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Dispensary/ReturnsToCheck.vue');
const section = read(
    'resources/js/pages/Dispensary/Partials/MedicineReturnsSection.vue',
);

test('DSP-7b: the Returns to check list is read only and links each row to its case', () => {
    assert.match(page, /<PageHeader title="Returns to check"/);
    // Page review 31 (owner, 8 Dec 2026: fewer words): the list note is gone; the button says where checking happens.
    assert.match(page, /'Open case to check'/);
    assert.match(page, /`\$\{row\.caseUrl\}#medicine-returns`/);
    assert.match(
        page,
        /Open case for \$\{selected\.medicine\}, \$\{selected\.visitNumber\}/,
    );
    assert.match(page, /title="No returns waiting"/);
    assert.match(page, /<StatusBadge status="waiting_check" \/>/);
    assert.match(
        page,
        /You recorded this\. Another CA Supervisor must check it\./,
    );
    // Nothing on the page writes: no form, post or router call other than paging.
    assert.doesNotMatch(
        page,
        /useForm|router\.post|router\.put|fetch\(|requestJson/,
    );
    assert.match(section, /id="medicine-returns"/);
});

test('DSP-7b: one list and a 44 px Open case button on the chosen return', () => {
    // Page review 31 (C): one list at every width; the chosen return's card holds the 44 px Open case button.
    assert.match(
        page,
        /<ul class="flex flex-col gap-2" aria-label="Returns to check">/,
    );
    assert.match(page, /class="mt-4 min-h-11 w-full justify-center"/);
    assert.doesNotMatch(
        page,
        /row\.note|note_encrypted/,
        'the Other note never reaches the list',
    );
});
