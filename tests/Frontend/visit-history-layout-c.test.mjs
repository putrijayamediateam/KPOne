import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 25 (owner, 8 Dec 2026, layout C): visit history with a blue patient and visit card on the left and the
// record on the right under sliding pill tabs; the bill is its own tab for billing roles only.
const page = readFileSync(
    new URL('../../resources/js/pages/Visits/History.vue', import.meta.url),
    'utf8',
);

test('one header, no repeated banner or subline, two columns', () => {
    assert.doesNotMatch(page, /history-banner|history-subline/);
    assert.match(page, /lg:grid-cols-\[minmax\(0,300px\)_minmax\(0,1fr\)\]/);
    assert.match(page, /data-testid="history-visit-card"/);
    assert.match(
        page,
        /dark:bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.30\)/,
    );
});

test('the tabs are sliding pills and the bill is a tab only for billing roles', () => {
    assert.doesNotMatch(page, /OperationalTabs/);
    assert.match(
        page,
        /role="tablist"\s*aria-label="Visit history content"[^>]*>\s*<SlidingPill \/>/,
    );
    assert.match(page, /:aria-selected="tab === item\.value"/);
    assert.match(
        page,
        /v-if="show\('bill'\) && history\.canSeeFinancial"[\s\S]*?data-testid="history-financial"/,
    );
    assert.doesNotMatch(page, /Billing details are not shown for your role/);
});

test('the Documents tab shows the newest MC, else offers the MC page under the same rule as the side button', () => {
    const docs = page.slice(page.indexOf('data-testid="history-documents"'));
    assert.match(
        docs,
        /v-if="mc"[\s\S]*?data-testid="history-mc"[\s\S]*?off work[\s\S]*?v-else-if="canOpenMc"[\s\S]*?Medical certificates of this visit/,
    );
    // The print copy is a plain page: a real link in its own tab, never an Inertia link; a void MC has no print link.
    assert.match(
        docs,
        /v-if="mc\.printUrl"\s*as-child[\s\S]*?<a\s*:href="mc\.printUrl"\s*target="_blank"\s*rel="noopener"/,
    );
    assert.match(
        page,
        /const canOpenMc = computed\([\s\S]*?!!props\.history\.consultation &&[\s\S]*?medical_certificates\.view\.branch/,
    );
    assert.doesNotMatch(page, /rounded-xl border bg-card/);
});

// Page review 25 additions (owner, 8 Dec 2026, C): time in clinic and tab badges.
test('the visit card shows time in clinic, split into waiting and seen to done', () => {
    const card = page.slice(
        page.indexOf('data-testid="history-visit-card"'),
        page.indexOf('data-testid="history-header-actions"'),
    );
    assert.match(card, /v-if="timeline\.totalMinutes !== null"/);
    assert.match(card, /duration\(timeline\.totalMinutes\)[\s\S]*?in clinic/);
    assert.match(card, /Waiting[\s\S]*?Seen to done/);
    assert.match(card, /aria-hidden="true"/);
    assert.match(page, /`\$\{minutes\} min`/);
});

test('tabs carry badges: counts, CA changes and how the bill stands', () => {
    assert.match(page, /row\.changeState !== 'unchanged'/);
    assert.match(page, /`\$\{changes\} changed`/);
    assert.match(page, /`\$\{myr\(state\.due_now\)\} due`/);
    assert.match(page, /'Pay later owed'/);
    assert.match(page, /'Settled'/);
    assert.match(page, /v-for="badge in item\.badges"/);
    assert.match(page, /amber: 'bg-amber-100 text-amber-800 dark:/);
});
