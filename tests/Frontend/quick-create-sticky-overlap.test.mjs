import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { parse } from '@vue/compiler-sfc';

const source = readFileSync(
    new URL(
        '../../resources/js/pages/Registration/Create.vue',
        import.meta.url,
    ),
    'utf8',
);
const template = parse(source).descriptor.template.content;

// Clean Look port (owner, 4 Dec 2026): as in the demo, the dialog body scrolls and the Cancel and Register buttons sit
// in a footer outside it, so the action never covers a field on any screen size (replaces the old sticky bar).
test('the Register action sits in a fixed footer outside the scrolling body and still submits the form', () => {
    const form = template.match(/<form\b[^>]*v-if="visitReady"[^>]*>/)?.[0];
    assert.ok(form, 'visit fields retain their existing form');
    assert.match(form, /id="register-visit-form"/);
    assert.match(form, /@submit\.prevent="submit"/);

    assert.match(
        template,
        /class="-m-1 flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-1"/,
    );
    assert.match(template, /flex-col gap-4 overflow-hidden rounded-\[20px\]/);

    const formEnd = template.indexOf(
        '</form>',
        template.indexOf('id="register-visit-form"'),
    );
    const footer = template.indexOf(
        'class="flex shrink-0 flex-wrap items-center justify-end gap-2 pt-1"',
    );
    assert.ok(
        formEnd > 0 && footer > formEnd,
        'the footer comes after the form, outside the scrolling body',
    );
    assert.doesNotMatch(template, /class="sticky bottom-0/);
    assert.match(
        template,
        /type="submit"\s+form="register-visit-form"\s+size="lg"/,
    );
});
