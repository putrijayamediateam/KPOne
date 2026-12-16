import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

// UI-P1-6 (audit R-03): IC boxes get the number keypad, room for dashes, an example and dashes on leaving.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const exports = {};
runInNewContext(
    ts.transpileModule(read('resources/js/lib/identity-input.ts'), {
        compilerOptions: { module: ts.ModuleKind.CommonJS },
    }).outputText,
    { exports },
);
const { dashNric, identityAttrs } = exports;

test('a 12-digit IC gets its dashes; anything else stays as typed', () => {
    assert.equal(dashNric('900101145678'), '900101-14-5678');
    assert.equal(dashNric('900101 14 5678'), '900101-14-5678');
    assert.equal(dashNric('900101-14-5678'), '900101-14-5678');
    assert.equal(dashNric('90010114567'), '90010114567');
    assert.equal(dashNric('A1234567'), 'A1234567');
    assert.equal(dashNric(''), '');
});

test('an IC box gets the number keypad and 14 characters; a passport box does not', () => {
    assert.equal(identityAttrs('nric').inputmode, 'numeric');
    assert.equal(identityAttrs('nric').maxlength, 14);
    assert.equal(identityAttrs('passport').inputmode, 'text');
    assert.equal(identityAttrs('passport').maxlength, 32);
});

test('the three patient IC boxes use the help', () => {
    for (const path of [
        'resources/js/pages/Patient/Create.vue',
        'resources/js/pages/Patient/Show.vue',
        'resources/js/pages/RegistrationReview/Show.vue',
    ]) {
        const source = read(path);
        assert.match(source, /v-bind="\s*identityAttrs\(/, path);
        assert.match(source, /= dashNric\(/, path);
    }
});
