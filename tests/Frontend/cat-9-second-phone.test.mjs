import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// CAT-9 (owner decision 2026-11-06, "go with CAT-9"): an optional second clinic phone in Business details.

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/BusinessDetails/Index.vue');
const flat = page.replace(/\s+/g, ' ');

test('the second phone box sits right after the first, optional and connected to its help and error', () => {
    // Rebuild page 12 (owner, 22 Dec 2026): the fields are boxes in one pop-up, listed in boxFields.
    const first = page.indexOf("key: 'phone',");
    const second = page.indexOf("key: 'phone_secondary',");
    assert.ok(first > 0 && second > first);
    assert.ok(second < page.indexOf("key: 'email',"));
    assert.match(
        flat,
        /key: 'phone_secondary', label: 'Second phone \(optional\)'/,
    );
    assert.match(flat, /key: 'phone', label: 'Phone \(optional\)'/);
    assert.match(
        flat,
        /For documents that show two numbers, as "Tel: A \/ B"\./,
    );
    assert.match(flat, /:message="form\.errors\[field\.key\]"/);
    assert.match(flat, /:id="`\$\{field\.key\}-help`"/);
});

test('the form loads, sends and clears the second phone', () => {
    assert.match(
        page,
        /phone_secondary: props\.letterhead\.details\.phone_secondary \?\? '',/,
    );
    assert.match(page, /'phone',\s+'phone_secondary',\s+'email',/);
});
