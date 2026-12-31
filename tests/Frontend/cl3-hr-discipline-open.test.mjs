import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const page = read('resources/js/pages/HR/Discipline.vue');
const composable = read('resources/js/composables/hr/useDisciplinePage.ts');

// Rebuild page 15 (29 Dec 2026): a case opens in a pop-up over the list, no longer in a pane beside it.
test('choosing a case opens it through a partial reload that the server records', () => {
    assert.match(page, /data-test="case-list"/);
    assert.match(page, /openCase\(c\.id\)/);
    assert.match(
        composable,
        /'\/hr\/discipline',\s+\{ tab: props\.discipline\.tab, open: id \}/,
    );
    assert.match(composable, /only:\s*\['discipline'\]/);
    assert.doesNotMatch(composable, /onMounted|watch\(/);
});

test('the pop-up is the full case, with every action of the case page', () => {
    assert.match(page, /import\('@\/pages\/HR\/DisciplineCase\.vue'\)/);
    assert.match(
        page,
        /<DisciplineCase\s+v-if="discipline\.open"[\s\S]{0,120}in-list/,
    );
});
