import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Owner, 28 Dec 2026: no "Who decides" box. The row and its pop-up say why a claim is not yours to decide.
const page = readFileSync('resources/js/pages/HR/Claims.vue', 'utf8');
const dialog = readFileSync(
    'resources/js/components/hr/claims/ClaimDialog.vue',
    'utf8',
);

test('a claim says why it is not yours to decide, on its row and in its pop-up', () => {
    assert.match(page, /refusal/);
    assert.match(dialog, /data-test="claim-refusal"/);
    assert.doesNotMatch(page, /InfoDisclosure|who-decides/);
});
