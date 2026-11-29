import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/HR/Discipline.vue', 'utf8');
const panel = readFileSync(
    'resources/js/components/hr/discipline/OpenCase.vue',
    'utf8',
);
const composable = readFileSync(
    'resources/js/composables/hr/useDisciplinePage.ts',
    'utf8',
);

test('the case list opens a case beside it through a partial reload that the server records', () => {
    assert.match(page, /data-test="case-list"/);
    assert.match(page, /:aria-pressed="/);
    assert.match(page, /openCase\(c\.id\)/);
    assert.match(page, /Choose a case to read it here\./);
    assert.match(
        composable,
        /'\/hr\/discipline',\s+\{ tab: props\.discipline\.tab, open: id \}/,
    );
    assert.match(composable, /only:\s*\['discipline'\]/);
});

test('the open case is read only and links to the full case page', () => {
    assert.match(panel, /Open the full case/);
    assert.match(panel, /variant="outline"/);
    assert.doesNotMatch(panel, /<form|<textarea|router\.post|\/files\//);
});

test('the page uses the standard frame', () => {
    assert.match(page, /max-w-7xl[^"]*px-4 py-4 md:px-5/);
});
