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

// Clean Look port (owner, 4 Dec 2026): the action never covers a field. Rebuild page 2 (owner, 21 Dec 2026): as in the
// prototype, the dark summary bar with Register visit follows the two cards inside the scrolling body.
test('the Register action sits after the form, never over a field, and still submits the form', () => {
    const form = template.match(
        /<form\b[^>]*id="register-visit-form"[^>]*>/,
    )?.[0];
    assert.ok(form, 'visit fields retain their existing form');
    assert.match(form, /@submit\.prevent="submit"/);

    assert.match(
        template,
        /class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto px-5 pt-1\.5 pb-4"/,
    );
    assert.match(template, /overflow-hidden rounded-\[22px\]/);

    const formEnd = template.indexOf(
        '</form>',
        template.indexOf('id="register-visit-form"'),
    );
    const bar = template.indexOf('data-testid="register-visit-summary"');
    assert.ok(
        formEnd > 0 && bar > formEnd,
        'the summary bar comes after the form',
    );
    assert.doesNotMatch(template, /class="sticky bottom-0/);
    assert.match(template, /type="submit"\s+form="register-visit-form"/);
});
