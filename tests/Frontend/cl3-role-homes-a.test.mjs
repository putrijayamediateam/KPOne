import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');

test('My day shows the branch tiles, the approvals desk and Branch watch only when the server sent them', () => {
    assert.match(
        page,
        /v-if="branchTiles\.length"[\s\S]*?data-test="day-branch-today"/,
    );
    assert.match(page, /v-if="desk"[\s\S]*?data-test="day-desk"/);
    assert.match(
        page,
        /v-if="watchRows\.length"[\s\S]*?data-test="day-branch-watch"/,
    );
});

test('the approvals desk only links to the desk of each source and decides nothing', () => {
    assert.match(page, /Approvals on your desk/);
    assert.match(
        page,
        /You\s+never\s+decide\s+something\s+you\s+recorded\s+yourself/,
    );
    const desk = page.slice(
        page.indexOf('id="day-desk"'),
        page.indexOf('id="day-watch"'),
    );
    assert.doesNotMatch(
        desk,
        /<button|router\.(post|put|patch|delete)|useForm/,
    );
});

test('each branch tile and watch row is built from a figure the server already computed', () => {
    for (const key of [
        'patientsToday',
        'averageWait',
        'cashYesterday',
        'staffOnShift',
        'notReady',
    ]) {
        assert.ok(page.includes(key), `${key} is read`);
    }
});

test('the approvals count is shown once: the strip tile and Waiting for me give way to the desk, and the branch card has no approvals tile', () => {
    assert.doesNotMatch(page, /approvalsWaiting/);
    assert.match(page, /if \(props\.waiting && !props\.desk\)/);
    assert.match(page, /v-if="waiting && !desk"/);
    const desk = page.slice(
        page.indexOf('id="day-desk"'),
        page.indexOf('id="day-watch"'),
    );
    assert.match(desk, /href="\/approvals"/);
    assert.match(desk, /Open Approvals &amp; tasks/);
});

const live = readFileSync('resources/js/composables/useLiveRefresh.ts', 'utf8');
const guard = readFileSync('resources/js/lib/liveRefreshGuard.ts', 'utf8');
const meHome = readFileSync(
    'resources/js/components/spaces/MeHome.vue',
    'utf8',
);

test('role homes B: My day refreshes itself about every 10 seconds with the Registration board care', () => {
    assert.match(page, /useLiveRefresh\(\[/);
    assert.doesNotMatch(page, /<SpaceAsOf/);
    assert.match(live, /PERIOD = 10_000/);
    assert.match(live, /document\.hidden/);
    assert.match(guard, /role="menu"/);
    assert.match(guard, /input, textarea, select/);
    assert.match(live, /Math\.min\(60_000/);
    assert.match(live, /MAX_FAILURES = 3/);
    assert.match(live, /Live refresh paused/);
});

test('role homes B: hero links with arrows, the For you card and the Apply word on the leave tile', () => {
    assert.match(page, /props\.heroLinks\.length \? props\.heroLinks/);
    assert.match(page, /day-pill-arrow/);
    assert.match(page, /data-test="day-for-you"/);
    assert.match(meHome, /data-test="me-tile-action"/);
});

test('role homes B: a refresh that Inertia cancels is not counted as a failure', () => {
    assert.match(live, /onCancel: \(\) => \{\s*cancelled = true;/);
    assert.match(live, /if \(cancelled\) \{[\s\S]*?\} else if \(succeeded\)/);
    assert.match(
        live,
        /\} else if \(succeeded\) \{[\s\S]*?\} else \{[\s\S]*?failures/,
    );
});

test('Daniel on #1484: the money card is Branch money and stock, amber figures carry a word, and stock is counted in one place', () => {
    assert.match(page, /Branch money and stock/);
    assert.doesNotMatch(page, /Branch money and targets/);
    assert.match(page, /item\$\{m\.reorder\.count === 1 \? '' : 's'\}/);
    assert.match(page, /batch\$\{m\.expiring\.count === 1 \? '' : 'es'\}/);
    assert.match(page, /label: 'Cash difference this month'/);
    // Branch watch no longer has its own low stock row (the card carries the stock figures from one rule).
    const watch = page.slice(
        page.indexOf('const watchRows'),
        page.indexOf('// Three quick links'),
    );
    assert.doesNotMatch(watch, /lowStock|Low stock/);
});
