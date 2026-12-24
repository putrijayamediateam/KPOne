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

// Rebuild page 12 (owner, 22 Dec 2026), design A (owner pick): the letterhead card on top, then one card per branch
// with its ticks; the fields are edited in one pop-up.
test('the branch cards sit under the letterhead card, under the one title, with their own heading', () => {
    assert.match(template, /<SettingsFrame current="business" \/>/);
    assert.equal((template.match(/<h1|<PageHeader/g) ?? []).length, 0);
    const title = template.indexOf('<SettingsFrame');
    const letterhead = template.indexOf('data-test="business-top-card"');
    const card = template.indexOf('data-testid="document-readiness"');
    assert.ok(letterhead > title && card > letterhead);
    assert.ok(card < template.indexOf('<form'));
    assert.match(
        template,
        /aria-labelledby="document-readiness-heading"[\s\S]*<h2\s+id="document-readiness-heading"[^>]*>\s*Document readiness/,
    );
    assert.match(template, /class="grid gap-3\.5 md:grid-cols-3"/);
});

test('"Letters blocked" names the letters, and a missing footer is a warning', () => {
    assert.match(
        page,
        /`Letters blocked: \$\{row\.blockedLetters\.join\(', '\)\}`/,
    );
    assert.match(page, /'Needs footer'/);
    assert.match(template, /\? 'Ready to print'\s*: readinessLabel\(row\)/);
    assert.match(
        page,
        /\{ k: 'Receipt footer', ok: row\.hasFooter, note: '' \}/,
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

test('each missing item is named beside its tick', () => {
    assert.match(page, /note: address\.join\(', '\)/);
    assert.match(page, /ok: !row\.missing\.includes\('phone or email'\)/);
    assert.match(template, /\(missing\)/);
});

test('the active branch card opens the fix in the pop-up; other branches say how to switch', () => {
    assert.match(template, /· this branch/);
    assert.match(template, /@click="openRowFix\(\$event, row\)"/);
    assert.match(template, /@click="openFix\(row\)"/);
    assert.match(
        page,
        /section\.value = fixSection\(row\);\s+editOpen\.value = true;/,
    );
    assert.match(
        template,
        /Switch to \{\{ row\.name \}\} in the side menu to edit\./,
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
    assert.match(template, /v-if="row\.isActive && canFix\(row\)"/);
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
