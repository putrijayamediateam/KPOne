import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

// UI-P1-2 (audit F-01): one money formatter, myr in types/billing.ts. The five screens that copied
// `RM ${(sen / 100).toLocaleString('en-MY', …)}` now use it: positive amounts print exactly as before, and a
// negative amount reads "−RM 12.00" like every other screen instead of "RM -12.00".
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const exports = {};
runInNewContext(
    ts.transpileModule(read('resources/js/types/billing.ts'), {
        compilerOptions: { module: ts.ModuleKind.CommonJS },
    }).outputText,
    { exports, require: createRequire(import.meta.url) },
);
const { myr } = exports;
const oldCopy = (sen) =>
    `RM ${(sen / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

test('the shared myr prints what the old copies printed for every amount from 0', () => {
    for (const sen of [0, 1, 5, 99, 100, 1050, 123450, 100000000, 999999999]) {
        assert.equal(myr(sen), oldCopy(sen), `sen ${sen}`);
    }

    assert.equal(myr(-1200), '−RM 12.00');
});

test('the five copies are gone and use the shared myr', () => {
    for (const path of [
        'resources/js/components/spaces/NextThings.vue',
        'resources/js/components/spaces/RoleHome.vue',
        'resources/js/pages/Agents/DailySummary.vue',
        'resources/js/pages/PanelInvoices/Index.vue',
        'resources/js/pages/PaymentReconciliations/Index.vue',
    ]) {
        const source = read(path);
        assert.match(
            source,
            /import \{ myr \} from '@\/types\/billing';/,
            path,
        );
        assert.doesNotMatch(source, /\(sen \/ 100\)\.toLocaleString/, path);
    }
});
