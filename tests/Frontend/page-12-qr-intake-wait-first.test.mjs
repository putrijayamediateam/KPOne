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

// Rebuild page 5 (owner, 22 Dec 2026, "sama mcm prototype"): one card "Online Check-in Requests" and one table of every
// form with the prototype's columns and words; the time-waiting column, the filter chips and the folded history went.
test('each form shows when it was sent, in the prototype columns', () => {
    for (const heading of ['Name', 'Reason', 'Coverage', 'Sent at', 'Status']) {
        assert.match(table, new RegExp(`<span>${heading}</span>`));
    }

    assert.match(
        table,
        /grid-cols-\[1\.6fr_1\.3fr_0\.9fr_0\.8fr_1\.2fr_0\.7fr\]/,
    );
    assert.doesNotMatch(table, /const longWait/);
    assert.match(
        table,
        /setInterval\(\(\) => \(now\.value = Date\.now\(\)\), 30_000\)/,
    );
});

test('a waiting form says Waiting, Being checked or Asked to correct, as in the prototype', () => {
    assert.match(table, /pending: 'Waiting'/);
    assert.match(table, /under_review: 'Being checked'/);
    assert.match(table, /correction_required: 'Asked to correct'/);
    assert.equal(table.match(/\{\{ chipLabel\(item\) \}\}/g)?.length, 1);
});

test('one table of every form: waiting first, then the history page, no filter chips', () => {
    assert.doesNotMatch(table, /OperationalTabs|:tabs="filters"/);
    assert.match(
        table,
        /\.\.\.pendingItems\.value,\s+\.\.\.historyItems\.value,/,
    );
    assert.equal(table.match(/v-for="item in shownItems"/g)?.length, 1);
});

test('the list refreshes itself every 15 seconds while visible, quietly, and stops when the tab closes', () => {
    assert.match(table, /poll = setInterval\(refresh, 15_000\)/);
    assert.match(table, /if \(refreshing \|\| document\.hidden\)/);
    assert.match(table, /only: \['qrIntakes'\]/);
    // The current address already carries the history page, so the refresh adds nothing to it.
    assert.doesNotMatch(table, /data: \{ qr_history_page/);
    assert.match(table, /showProgress: false/);
    assert.match(table, /clearInterval\(clock\);\s+clearInterval\(poll\);/);
});

test('a form that arrives after the tab opened is marked Just in for two minutes', () => {
    assert.match(
        table,
        /new Map<string, number>\(\s+props\.items\.map\(\(item\) => \[item\.publicId, 0\]\)/,
    );
    assert.match(table, /> now\.value - 120_000/);
    assert.equal(table.match(/>Just in<\/span/g)?.length, 1);
});

test('Verify oldest opens the oldest form that can be verified and names what it does', () => {
    assert.match(
        table,
        /pendingItems\.value\.find\(\(item\) => item\.canVerify\)/,
    );
    assert.match(table, /aria-label="Verify the oldest waiting form"/);
});

test('the card is titled as in the prototype and the history still pages', () => {
    assert.match(table, /Online Check-in Requests<\/h2>/);
    assert.match(
        table,
        /class="text-\[13px\] font-bold text-\[#006ae0\] dark:text-primary"\s+>Review<\/Link/,
    );
    assert.match(table, /history-page-change/);
    assert.doesNotMatch(table, /:aria-expanded="showHistory"/);
});
