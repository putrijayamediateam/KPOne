import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const css = readFileSync('resources/css/space-shell-layout.css', 'utf8');

test('at 479 px and below the odd last My day tile spans the row', () => {
    assert.match(
        css,
        /max-width: 479px\) \{[\s\S]*?\.space-tiles\.is-fill\s*> li:last-child:nth-child\(odd\) \{\s*grid-column: 1 \/ -1/,
    );
});

test('at 479 px and below a status chip sits under the name in My day rows', () => {
    assert.match(
        css,
        /\.space-row:has\(\[data-slot='status-badge'\]\) \{\s*display: grid/,
    );
    assert.match(
        css,
        /> \[data-slot='status-badge'\] \{\s*grid-column: 1;\s*grid-row: 2/,
    );
});
