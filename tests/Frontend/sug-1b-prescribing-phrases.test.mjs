import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const phrases = readFileSync(
    'resources/js/pages/ConsultationSettings/Phrases.vue',
    'utf8',
).replace(/\s+/g, ' ');
const settings = readFileSync(
    'resources/js/pages/ConsultationSettings/Index.vue',
    'utf8',
).replace(/\s+/g, ' ');
const review = readFileSync(
    'resources/js/pages/SuggestionReview/Index.vue',
    'utf8',
).replace(/\s+/g, ' ');

test('The phrases page asks for both languages, limits each to 60 characters and sends versions and retry keys', () => {
    assert.match(phrases, /const MAX = 60/);
    assert.match(phrases, /:maxlength="MAX"/);
    assert.match(phrases, /Bahasa Melayu/);
    assert.match(phrases, /label_en/);
    assert.match(phrases, /label_ms/);
    assert.match(phrases, /idempotency_key: key/);
    assert.match(phrases, /lock_version: phrase\.lockVersion/);
    assert.match(phrases, /expected_branch_id: props\.branchId/);
    assert.match(phrases, /'Pending review'/);
    assert.match(phrases, /A changed wording goes back to a doctor for review/);
    assert.match(phrases, /Saved orders keep their text/);
    assert.doesNotMatch(phrases, /localStorage|sessionStorage|Delete|v-html/);
});

test('The phrases page names every action and keeps one label size', () => {
    assert.match(
        phrases,
        />Edit<span class="sr-only"> \{\{ phrase\.labelEn \}\}/,
    );
    assert.match(
        phrases,
        /@click="toggle\(editing\)" >\{\{ editing\.active \? 'Archive' : 'Restore' \}\}/,
    );
    assert.match(phrases, /Add phrase/);
    // Settings rebuild (owner OK pending, 22 Dec 2026): the shared Settings header marks this page as the current one.
    assert.match(phrases, /<SettingsFrame current="phrases" \/>/);
});

test('Consultation settings links to the phrases page, and the review page approves phrases too', () => {
    // Page review (owner OK, 9 Dec 2026): the link now comes from the shared clinic settings tabs.
    // Settings rebuild (owner OK pending, 22 Dec 2026): the tabs now sit inside the shared Settings header.
    assert.match(settings, /<SettingsFrame current="consultation" \/>/);
    assert.match(
        readFileSync(
            'resources/js/components/settings/ClinicSettingsTabs.vue',
            'utf8',
        ),
        /href: '\/consultation-settings\/phrases'/,
    );
    assert.match(review, /@click="approve\(d, tab\)"/);
    assert.match(review, /type Tab = 'diagnoses' \| 'phrases'/);
    assert.match(review, /d\.enteredLabel/);
    assert.match(review, /count: props\.phraseDraftTotal/);
});

test('The phrase dialogs show live counters, use the shared select and explain a disabled Confirm', () => {
    assert.match(phrases, /addForm\.label_en\.length \}\} \/ \{\{ MAX \}\}/);
    assert.match(phrases, /editForm\.label_ms\.length \}\} \/ \{\{ MAX \}\}/);
    assert.match(phrases, /Enter both English and Bahasa Melayu to continue\./);
    assert.match(phrases, /:disabled="addForm\.processing \|\| addIncomplete"/);
    assert.match(phrases, /OperationalSelect/);
    assert.match(phrases, /min-h-11 lg:min-h-10/);
    assert.doesNotMatch(phrases, /<select/);
});
