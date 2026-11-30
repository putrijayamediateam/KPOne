import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/Agents/Assistant.vue', 'utf8');

test('the ask button reads Show answer and the empty hint names it', () => {
    assert.match(page, /data-test="assistant-ask"[\s\S]*?Show answer/);
    assert.match(page, /then press Show answer\./);
});

test('"Want to ask anything else?" links to the daily summary only when the server menu offers it', () => {
    assert.match(page, /Want to ask anything else\?/);
    assert.match(page, /'\/agents\/daily-summary'/);
    assert.match(page, /v-if="dailySummaryHref"/);
    assert.doesNotMatch(page, /router\.(post|put|patch|delete)\([^)]*daily/);
});
