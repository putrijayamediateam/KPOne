import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/HR/Leave.vue', 'utf8');

test('a waiting request shows the balance now, the cover on its days and the week of decisions', () => {
    // Demo port: the balance is a tile (Balance now / Left after this) in the detail card.
    assert.match(page, /Balance now[\s\S]{0,200}selectedPending\.balanceNow/);
    assert.match(page, /data-test="roster-on"/);
    assert.match(page, /Roster on those days/);
    assert.match(page, /Decided this week/);
    assert.match(page, /Decided\s+\{\{\s*r\.decidedOn\s*\}\}/);
    assert.match(page, /at\s+\{\{\s*selectedPending\.rosterBranch\s*\}\}/);
    assert.match(page, /data-test="decided-list"/);
    assert.match(page, /Nothing was decided in the last 7 days\./);
});

test('the decided list is read only', () => {
    const start = page.indexOf('data-test="decided-list"');
    const end = page.indexOf('id="approved-title"');

    assert.ok(start > 0 && end > start);
    assert.doesNotMatch(page.slice(start, end), /<Button|@click|router\./);
});
