import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

// CAT-1b (owner decision 2026-11-05): an empty price amount is refused, never
// published as RM 0.00. A typed 0.00 stays allowed.

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('rmToSen keeps the distinction between an empty box and a typed 0.00', () => {
    const javascript = ts.transpileModule(
        read('resources/js/lib/money.ts').replaceAll('export ', ''),
        { compilerOptions: { target: ts.ScriptTarget.ES2022 } },
    ).outputText;
    const rmToSen = runInNewContext(`${javascript}\nrmToSen`, {});

    assert.equal(rmToSen(''), null);
    assert.equal(rmToSen('   '), null);
    assert.equal(rmToSen('0'), 0);
    assert.equal(rmToSen('0.00'), 0);
    assert.equal(rmToSen(' 1.50 '), 150);
    assert.ok(Number.isNaN(rmToSen('abc')));
});

// Daniel's follow-ups on the CAT-1 screens, carried in CAT-1b.
test('catalogue dialog titles are in sentence case', () => {
    const medicine = read('resources/js/pages/Medicine/Index.vue');
    const service = read('resources/js/pages/ClinicalService/Index.vue');

    assert.doesNotMatch(medicine, /'(Add|Edit) Medicine'/);
    // Owner, 22 Dec 2026 (changed assertion): the prototype's "Edit product" title.
    assert.match(medicine, /editing \? 'Edit product' : 'Add medicine'/);
    assert.doesNotMatch(service, /'(Add|Edit) Clinical Service'/);
    assert.match(service, /'Edit clinical service'/);
});
