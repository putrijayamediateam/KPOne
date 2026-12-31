import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// CAT-4 (owner decision 2026-11-05): a read-only document readiness card on Business details, with Daniel's
// design review points pinned.

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/BusinessDetails/Index.vue');
const cards = read('resources/js/components/settings/BranchCards.vue');
const template = page.slice(page.indexOf('<template>'));
const service = read(
    'app/Domain/Organisation/BusinessDetails/DocumentReadinessService.php',
);

// Settings page 2 (owner, 29 and 31 Dec 2026): the company, then one card per branch (BranchCards), and one form pop-up.
test('the branch cards sit above the form, under the one title', () => {
    assert.match(template, /<SettingsFrame current="business" \/>/);
    assert.equal((template.match(/<h1|<PageHeader/g) ?? []).length, 0);
    const title = template.indexOf('<SettingsFrame');
    const card = template.indexOf('<BranchCards');
    assert.ok(card > title && card < template.indexOf('<form'));
    assert.match(cards, /data-test="company"[\s\S]*data-test="branch-card"/);
});

test('"Letters blocked" names the letters, and a missing footer is a warning', () => {
    assert.match(cards, /`Blocked: \$\{row\.blockedLetters\.join\(', '\)\}`/);
    assert.match(
        cards,
        /needs_footer: \{\s*label: 'Footer not set',\s*tone: 'warning'/,
    );
    assert.match(
        cards,
        /letters_blocked: \{\s*label: 'Letters blocked',\s*tone: 'danger'/,
    );
    assert.match(
        service,
        /\$logoState === 'unavailable' => \['MC', 'referral', 'attendance'\],/,
    );
    assert.match(
        service,
        /! \$detailsComplete \|\| \$logoState === 'retired' => \['referral', 'attendance'\],/,
    );
    assert.match(
        service,
        /'status' => \$blockedLetters !== \[\] \? 'letters_blocked' : \(\$hasFooter \? 'ready' : 'needs_footer'\)/,
    );
});

test('the footer is its own tick, never in the blocking list', () => {
    assert.doesNotMatch(service, /\$missing\[\] = 'print footer'/);
});

test('each missing item is named in the branch details', () => {
    assert.match(cards, /`Missing: \$\{row\.missing\.join\(', '\)\}`/);
});

test('Edit details opens the form at what is missing, and switches to another branch first', () => {
    assert.equal((cards.match(/>Edit details</g) ?? []).length, 1);
    assert.match(
        page,
        /section\.value = fixSection\(row\);\s+editOpen\.value = true;/,
    );
    assert.match(
        page,
        /if \(branchId === props\.letterhead\.branchId\) \{\s*open\(\);\s*\} else \{\s*switching\.value = true;\s*router\.post\(\s*'\/branch-context'/,
    );

    for (const anchor of [
        '#print-footer-heading',
        '#logo',
        '#clinic-details-heading',
    ]) {
        assert.ok(page.includes(`'${anchor}'`), `no target ${anchor}`);
    }
});

test('a viewer who cannot edit is told so in the form', () => {
    assert.match(template, /Only an authorised\s+editor can save changes\./);
    assert.match(
        page,
        /row\.logoState === 'retired' \|\| row\.logoState === 'unavailable'/,
    );
});

test('the empty state uses the shared component, and the page writes nothing new', () => {
    assert.match(cards, /title="No active branches\."/);
    assert.match(page, /\{ readiness: \(\) => \[\], directory: undefined \}/);
    assert.doesNotMatch(
        service,
        /->create\(|->save\(|->update\(|->delete\(|lockForUpdate|Storage::disk\('local'\)->put/,
    );
});
