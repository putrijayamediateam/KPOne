import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const day = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');

test('the Panel home shows Panel work, Panel figures and price changes only when the server sent them', () => {
    assert.match(
        day,
        /v-if="panelTiles\.length"[\s\S]*?data-test="day-panel-work"/,
    );
    assert.match(day, /Panel work at \{\{ panelHome\?\.branchName \}\}/);
    assert.match(
        day,
        /v-if="\s*\(panelHome\?\.figures && !financeHome\) \|\|\s*panelHome\?\.priceChanges\s*"[\s\S]*?data-test="day-panel-figures"/,
    );
    assert.match(day, /Panel price changes waiting/);
});

test('an overdue count or an amount over 90 days carries its words, not colour alone', () => {
    assert.match(day, /Overdue claims need action/);
    assert.match(day, /r\.over90/);
});

test('the Panel block is refreshed with the rest of the page', () => {
    const only = day.slice(
        day.indexOf('useLiveRefresh(['),
        day.indexOf(']);', day.indexOf('useLiveRefresh([')),
    );
    assert.match(only, /'panelHome'/);
});
