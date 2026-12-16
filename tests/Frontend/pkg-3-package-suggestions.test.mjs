import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// PKG-3 (owner, 14 Dec 2026): soft package suggestions above the treatment section, doctor only, rules only.
const strip = readFileSync(
    'resources/js/pages/Clinical/Partials/PackageSuggestionsStrip.vue',
    'utf8',
);
const show = readFileSync('resources/js/pages/Clinical/Show.vue', 'utf8');

test('the strip sits above the treatment plan in the Medicines and services tab', () => {
    const at = show.indexOf('<PackageSuggestionsStrip');
    assert.ok(at > show.indexOf('aria-label="Medicines and services"'));
    assert.ok(at < show.indexOf('<TreatmentPlanPanel'));
    // PKG-5: the rule-based cards come first; Iris's picks are added after them.
    assert.match(show, /:suggestions="packageSuggestions"/);
    assert.match(
        show,
        /const packageSuggestions = computed\(\(\) => \[\s*\.\.\.props\.clinical\.packageSuggestions,/,
    );
});

test('the strip shows nothing when no package matches, and Not now only hides a card in this browser', () => {
    assert.match(strip, /v-if="shown\.length"/);
    assert.match(strip, /doctor only/);
    assert.match(strip, /localStorage/);
    assert.doesNotMatch(strip, /router\.|useForm|fetch\(/);
});
