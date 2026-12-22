import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// CAT-4 (owner decision 2026-11-05): a read-only document readiness card on Business details, with Daniel's
// design review points pinned.

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/BusinessDetails/Index.vue');
const template = page.slice(page.indexOf('<template>'));
const service = read(
    'app/Domain/Organisation/BusinessDetails/DocumentReadinessService.php',
);

// Rebuild page 12 (owner, 22 Dec 2026): the prototype's Document readiness table (Branch, Full address, Footer) beside
// a Business details summary; the fields are edited in one pop-up.
test('the card sits at the top of Business details, under the one title, with its own h2', () => {
    assert.match(template, /<SettingsFrame current="business" \/>/);
    assert.equal((template.match(/<h1|<PageHeader/g) ?? []).length, 0);
    const title = template.indexOf('<SettingsFrame');
    const card = template.indexOf('data-testid="document-readiness"');
    assert.ok(card > title);
    assert.ok(card < template.indexOf('<form'));
    assert.match(
        template,
        /aria-labelledby="document-readiness-heading"[\s\S]*<h2\s+id="document-readiness-heading"[^>]*>\s*Document readiness/,
    );
    assert.match(
        template,
        /<th[^>]*>Branch<\/th>[\s\S]*Full address[\s\S]*<th[^>]*>Footer<\/th>/,
    );
});

test('"Letters blocked" names the letters, and a missing footer is a warning', () => {
    assert.match(
        page,
        /`Letters blocked: \$\{row\.blockedLetters\.join\(', '\)\}`/,
    );
    assert.match(template, /v-if="row\.status === 'letters_blocked'"/);
    assert.match(template, /row\.hasFooter \? 'Set' : 'Needs footer'/);
    assert.match(
        template,
        /bg-\[#fff4dc\] text-\[#8a5a00\] dark:bg-amber-500\/15 dark:text-amber-300/,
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

test('the footer is its own column, never in the blocking list', () => {
    assert.doesNotMatch(service, /\$missing\[\] = 'print footer'/);
});

test('the full missing list shows in the Full address column', () => {
    assert.match(template, /Missing: \{\{ row\.missing\.join\(', '\) \}\}/);
    assert.match(template, /data-testid="missing-full"/);
});

test('the active branch row opens the fix in the pop-up; other branches say how to switch', () => {
    assert.match(template, /\(this branch\)/);
    assert.match(template, /@click="openRowFix\(\$event, row\)"/);
    assert.match(
        page,
        /section\.value = fixSection\(row\);\s+editOpen\.value = true;/,
    );
    assert.match(
        template,
        /`Switch to \$\{row\.name\} in the side menu to edit\.`/,
    );

    for (const anchor of [
        '#print-footer-heading',
        '#logo',
        '#clinic-details-heading',
    ]) {
        assert.ok(page.includes(`'${anchor}'`), `no target ${anchor}`);
    }
});

test('a viewer who cannot edit is sent to an editor unless only the footer is missing', () => {
    assert.match(
        page,
        /const canFix = \(row: Readiness\) =>\s*props\.canEdit \|\| \(row\.detailsComplete && !logoBroken\(row\)\);/,
    );
    assert.match(
        template,
        /row\.isActive &&\s*!canFix\(row\) &&\s*row\.missing\.length/,
    );
    assert.match(template, /Ask an editor to complete these details\./);
    assert.match(
        page,
        /row\.logoState === 'retired' \|\| row\.logoState === 'unavailable'/,
    );
});

test('the empty state uses the shared component, and the page writes nothing new', () => {
    assert.match(template, /title="No active branches\."/);
    assert.match(page, /\{ readiness: \(\) => \[\] \}/);
    assert.doesNotMatch(
        service,
        /->create\(|->save\(|->update\(|->delete\(|lockForUpdate|Storage::disk\('local'\)->put/,
    );
});
