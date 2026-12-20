import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/Queue/Index.vue', import.meta.url),
    'utf8',
);

// Clinic operation (owner, 19 Dec 2026): the Consultation queue looks like the Registration board, so the header
// links to Visits today and the Waiting-room TV are gone; both pages stay in the side panel (Registration board,
// and Settings › Clinic settings for the TV).
test('the queue header carries no links to Visits today or the TV settings', () => {
    assert.doesNotMatch(page, /headerLinks/);
    assert.doesNotMatch(page, /label: 'Visits today'/);
    assert.doesNotMatch(page, /label: 'Waiting-room TV'/);
});
