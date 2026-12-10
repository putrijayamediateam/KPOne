import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 16 (owner, 7 Dec 2026): the doctor's triage view uses layout C: reading tiles with the change since the
// triage before, a zone card in the zone's colour and a timeline of every triage; no outlined boxes.
const page = readFileSync(
    new URL('../../resources/js/pages/Triage/View.vue', import.meta.url),
    'utf8',
);
const loose = page.replace(/\s+/g, ' ');

test('the header leads with the patient and uses the one back button', () => {
    assert.match(loose, /<PageHeader :title="visit\.patientName"/);
    // Page review 20 (owner, 8 Dec 2026): opened from the consultation, Back falls back to it; otherwise to My queue.
    assert.match(
        loose,
        /<BackLink :href=" fromConsultation \? `\/visits\/\$\{encodeURIComponent\(visit\.visitNumber\)\}\/encounter` : '\/queue' " :label="fromConsultation \? 'Consultation' : 'My queue'" \/>/,
    );
    assert.doesNotMatch(page, /<Link href="\/queue">My queue<\/Link>/);
});

test('the timeline picks which triage the tiles show, newest first, and marks the one shown', () => {
    assert.match(page, /const selected = ref\(0\)/);
    assert.match(page, /props\.saves\[selected\.value \+ 1\]/);
    assert.match(loose, /v-for="\(item, index\) in saves"/);
    assert.match(loose, /@click="selected = index"/);
    assert.match(loose, /selected === index \? 'true' : undefined/);
});

test('each tile says how the reading changed since the triage before, from data already on the page', () => {
    assert.match(page, /return 'Same as before';/);
    assert.match(page, /`\$\{up \? '↑' : '↓'\} from \$\{earlier\}`/);
    assert.match(page, /keys: \['systolic_bp', 'diastolic_bp'\]/);
    // Still view only: nothing to post.
    assert.doesNotMatch(
        page,
        /useForm|router\.(post|put|patch)|lock_version|idempotency_key/,
    );
});

test('signs are tinted chips, one line when none, and the zone card takes the zone colour', () => {
    assert.match(
        page,
        /'No red flags or yellow signs'|No red flags or yellow signs/,
    );
    assert.match(loose, /<span class="sr-only">Red flag: <\/span\s*>/);
    assert.match(loose, /currentZone \? zoneWash\(currentZone\) : 'bg-card'/);
    assert.match(page, /the CA chose/);
    assert.doesNotMatch(page, /rounded-xl border|list-disc/);
});
