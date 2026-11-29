import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';

// The Registration board reads "Dr. <name>" like the demo. The real helper is compiled from source.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const source = read('resources/js/lib/presentation.ts');
const start = source.indexOf('export const doctorDisplayName');
const fragment = source.slice(start);
const compiled = ts.transpileModule(fragment, {
    compilerOptions: {
        module: ts.ModuleKind.CommonJS,
        target: ts.ScriptTarget.ES2022,
    },
}).outputText;
const moduleBox = { exports: {} };
Function('exports', 'module', compiled)(moduleBox.exports, moduleBox);
const { doctorDisplayName } = moduleBox.exports;

test('a doctor reads as Dr. <name>, once', () => {
    assert.equal(doctorDisplayName('Farah N.'), 'Dr. Farah N.');
    assert.equal(doctorDisplayName('Dr. Amir'), 'Dr. Amir');
    assert.equal(doctorDisplayName('Dr Synthetic'), 'Dr Synthetic');
    assert.equal(doctorDisplayName('  dr. lee  '), 'dr. lee');
});

test('no doctor reads Unassigned', () => {
    assert.equal(doctorDisplayName(null), 'Unassigned');
    assert.equal(doctorDisplayName(undefined), 'Unassigned');
    assert.equal(doctorDisplayName('   '), 'Unassigned');
});

test('the Registration board shows the doctor through the helper', () => {
    // The Registration board's own layout; the Queue board's table is left as it was.
    for (const path of [
        'resources/js/components/patient-board/RegistrationBoardRows.vue',
    ]) {
        const file = read(path);
        assert.ok(file.includes('doctorDisplayName(row.doctorName)'), path);
        assert.ok(!file.includes("row.doctorName ?? 'Unassigned'"), path);
    }
});
