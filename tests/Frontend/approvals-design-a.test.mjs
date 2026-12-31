import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/Approvals/Index.vue', import.meta.url),
    'utf8',
);

test('Approvals A: one table with the six columns, cards on a phone, and one button a row', () => {
    for (const heading of ['Type', 'Request', 'Branch', 'Waiting', 'Check']) {
        assert.match(page, new RegExp(`>\\s*${heading}\\s*</th>`));
    }

    assert.match(page, /<table class="w-full text-\[14px\] max-md:hidden">/);
    assert.match(page, /<ul class="md:hidden">/);
    assert.equal(page.match(/v-if="x\.quick"/g).length, 2);
    assert.doesNotMatch(page, /approvals-detail|row-chosen/);
});

test('Approvals A: the request opens in the blue-card pop-up with its checks, facts and page', () => {
    assert.match(page, /<HrFormDialog\s+v-if="chosen"/);
    assert.match(page, /v-for="check in chosen\.checks"/);
    assert.match(page, /v-for="\[label, value, href\] in chosen\.facts"/);
    assert.match(page, /Open in \{\{ chosen\.page\.label \}\}/);
});

test("Approvals A: a decision goes to the module's own route and comes back here", () => {
    assert.match(page, /router\.visit\(to\.url, \{/);
    assert.match(page, /headers: \{ 'X-Return-To': 'approvals' \}/);
    assert.match(page, /\[to\.key\]: keys\.get\(slot\)!/);
    // A refusal is shown on the request, never as a blank error page.
    assert.match(
        page,
        /onError:[\s\S]*?refused\(Object\.values\(errors\)\[0\]\)/,
    );
    assert.match(page, /response\.status === 403/);
    // The page decides no rule of its own.
    assert.doesNotMatch(page, /auth\.user|permissions|hasRole|can\(/);
});
