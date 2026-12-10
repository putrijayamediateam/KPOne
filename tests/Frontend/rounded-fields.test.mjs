import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Owner, 7 Dec 2026: bordered fields are never square; single-line fields are pills, text boxes have soft corners.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const ui = 'resources/js/components/ui';

test('the shared input, list, date fields and icon buttons are pills; text boxes are soft', () => {
    assert.match(read(`${ui}/input/Input.vue`), /min-w-0 rounded-full border/);
    assert.match(
        read(`${ui}/select/SelectTrigger.vue`),
        /justify-between gap-2 rounded-full border/,
    );
    assert.match(read(`${ui}/date-field/DateField.vue`), /: 'rounded-full',/);
    assert.match(
        read(`${ui}/date-field/MonthField.vue`),
        /min-w-0 rounded-full border/,
    );
    assert.match(read(`${ui}/textarea/Textarea.vue`), /rounded-2xl/);
    assert.doesNotMatch(read(`${ui}/button/index.ts`), /rounded-\[10px\]/);
});

test('every hand-made bordered field follows, except joined fields and the patient underline look', () => {
    const css = read('resources/css/app.css');

    assert.match(css, /select\s+\)\.border:not\(/);
    assert.match(css, /\[class\*='rounded-l-'\],\s+\[class\*='rounded-r-'\]/);
    assert.match(css, /border-radius: 9999px;/);
    assert.match(css, /textarea\.border:not\([\s\S]+?border-radius: 1rem;/);
});

test('a rounded native select draws its own chevron inside the curve (owner, 8 Dec 2026)', () => {
    const css = readFileSync(
        new URL('../../resources/css/app.css', import.meta.url),
        'utf8',
    );
    const rule = css.match(/select\.border:not\(\s*\[multiple\],[\s\S]*?\}/);
    assert.ok(rule, 'native select chevron rule found');
    assert.match(rule[0], /appearance: none;/);
    assert.match(rule[0], /padding-right: 2\.25rem;/);
    assert.match(rule[0], /background-position: right 0\.85rem center;/);
});
