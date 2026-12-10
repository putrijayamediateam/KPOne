import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 12 (owner, 7 Dec 2026): the Online Check-in Requests tab uses layout B: filter chips, a self-refreshing
// table led by the time waiting, Verify oldest, and history folded away.
const table = readFileSync(
    new URL(
        '../../resources/js/components/registration/QrIntakeTable.vue',
        import.meta.url,
    ),
    'utf8',
);

test('each waiting form leads with its time waiting, amber from 30 minutes, kept current', () => {
    assert.match(
        table,
        /const longWait = \(item: QrIntakeItem\) => minutesWaiting\(item\) >= 30;/,
    );
    assert.equal(
        table.match(/longWait\(item\) \? 'text-warning-strong' : ''/g)?.length,
        2,
    );
    assert.match(
        table,
        /setInterval\(\(\) => \(now\.value = Date\.now\(\)\), 30_000\)/,
    );
    assert.match(
        table,
        /minutes < 1 \? 'Now' : formatElapsedMinutes\(minutes\)/,
    );
});

test('a waiting form says New, Being checked or Asked to fix instead of Pending', () => {
    assert.match(table, /pending: 'New'/);
    assert.match(table, /under_review: 'Being checked'/);
    assert.match(table, /correction_required: 'Asked to fix'/);
    assert.equal(table.match(/\{\{ chipLabel\(item\) \}\}/g)?.length, 4);
});

test('filter chips replace the tiles and narrow the waiting list', () => {
    assert.doesNotMatch(table, /const tiles|new patients/);
    assert.match(table, /label: 'All', count: pendingItems\.value\.length/);
    assert.match(
        table,
        /<OperationalTabs[\s\S]*?variant="segmented"[\s\S]*?:tabs="filters"/,
    );
    assert.equal(table.match(/v-for="item in shownItems"/g)?.length, 2);
    assert.match(table, /'No waiting forms in this filter\.'/);
});

test('the list refreshes itself every 15 seconds while visible, quietly, and stops when the tab closes', () => {
    assert.match(table, /poll = setInterval\(refresh, 15_000\)/);
    assert.match(table, /if \(refreshing \|\| document\.hidden\)/);
    assert.match(table, /only: \['qrIntakes'\]/);
    // The current address already carries the history page, so the refresh adds nothing to it.
    assert.doesNotMatch(table, /data: \{ qr_history_page/);
    assert.match(table, /showProgress: false/);
    assert.match(table, /clearInterval\(clock\);\s+clearInterval\(poll\);/);
    assert.match(table, /'Updated just now'/);
});

test('a form that arrives after the tab opened is marked Just in for two minutes', () => {
    assert.match(
        table,
        /new Map<string, number>\(\s+props\.items\.map\(\(item\) => \[item\.publicId, 0\]\)/,
    );
    assert.match(table, /> now\.value - 120_000/);
    assert.equal(table.match(/>Just in<\/span/g)?.length, 2);
});

test('Verify oldest opens the oldest form that can be verified and names what it does', () => {
    assert.match(
        table,
        /pendingItems\.value\.find\(\(item\) => item\.canVerify\)/,
    );
    assert.match(table, /aria-label="Verify the oldest waiting form"/);
});

test('the desktop table has headings, history folds under a labelled button', () => {
    for (const heading of ['Waiting', 'Patient', 'Reason', 'Status']) {
        assert.match(table, new RegExp(`<span>${heading}</span>`));
    }

    assert.equal(table.match(/:aria-expanded="showHistory"/g)?.length, 2);
    assert.match(
        table,
        /History · \{\{ history\.total \}\} accepted, rejected or\s+expired/,
    );
    assert.match(
        table,
        /\[purpose\(item\), item\.summary\?\.duration\]\.filter\(Boolean\)\.join\(' · '\)/,
    );
});
