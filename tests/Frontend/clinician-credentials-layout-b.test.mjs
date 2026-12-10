// Page 90 Clinician credentials, layout B (owner, 9 Dec 2026): People hub header, filter pills over the list,
// a blue person card with the form, change history under it, and the long notes in Helpful info.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/ClinicianCredentials/Index.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('Clinician credentials sits in the People hub header like Credentials', () => {
    assert.match(flat, /<PageHeader eyebrow="Human Capital"/);
    assert.match(
        flat,
        /<HrHubTabs hub="people" current="clinician-credentials" \/>/,
    );
    assert.match(
        flat,
        /flex min-w-0 flex-1 flex-col gap-4 pt-4 pb-5 text-\[14px\] leading-\[1\.45\]/,
    );
    assert.match(flat, /Not an automated MMC or APC check\./);
    assert.doesNotMatch(flat, />Settings</);
});

test('the summary counts are filter pills with blue badges over the list', () => {
    assert.match(flat, /data-testid="credential-strip"/);
    assert.match(flat, /<SlidingPill \/>/);
    assert.match(flat, /:aria-pressed="listFilter === pill.value"/);
    assert.match(flat, /<span :class="pillBadge">\{\{ pill.count \}\}<\/span>/);
    assert.match(flat, /v-for="clinician in shownClinicians"/);
    assert.match(page, /c\.active && c\.verified/);
    assert.match(page, /c\.active && !c\.verified/);
});

test('the chosen clinician is a blue card with the two fields side by side and history below', () => {
    assert.match(flat, /lg:grid-cols-\[18rem_minmax\(0,1fr\)\]/);
    assert.match(
        flat,
        /id="credential-panel"[^>]*bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/,
    );
    assert.match(
        flat,
        /id="credential-form" class="grid gap-4 sm:grid-cols-2"/,
    );
    assert.match(flat, /<Input id="professional-name"/);
    assert.match(flat, /<Input id="mmc-number"/);
    assert.match(flat, /aria-label="Change history"/);
    assert.match(flat, /<HelpfulInfo[^>]*:about="helpAbout"/);
    assert.match(page, /matchMedia\('\(max-width: 1023px\)'\)/);
});
