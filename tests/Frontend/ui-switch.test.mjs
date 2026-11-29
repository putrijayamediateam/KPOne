// Clean Look: the shared Switch keeps the aria and keyboard contract of the older hand-made switches.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { compileScript, parse } from '@vue/compiler-sfc';
import { renderToString } from '@vue/server-renderer';
import ts from 'typescript';
import { createSSRApp, h } from 'vue';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const source = read('resources/js/components/ui/switch/Switch.vue');

test('Switch is a native button with role switch, so Space and Enter toggle it', () => {
    const template = parse(source).descriptor.template.content;
    assert.match(template, /<button[\s\S]*type="button"[\s\S]*role="switch"/);
    assert.match(template, /:aria-checked="modelValue"/);
    assert.match(template, /:disabled="disabled"/);
    assert.match(template, /@click="toggle"/);
    assert.doesNotMatch(template, /@keydown|@keyup|tabindex/);
});

test('Switch track is 44 x 26 with a 22 px knob, success when on, and the word beside it', () => {
    assert.match(source, /h-\[26px\] w-11/);
    assert.match(source, /size-\[22px\]/);
    assert.match(source, /bg-success/);
    assert.match(source, /min-h-11/);
    // The Off track has a visible edge (--input, about 3.4:1 on white) so it reads without colour alone.
    assert.match(source, /border-input bg-muted/);
    assert.match(source, /border-transparent bg-success/);
    assert.match(source, /focus-visible:ring-2/);
    assert.match(source, /motion-reduce:transition-none/);
});

const require = createRequire(import.meta.url);
const transpile = (code) =>
    ts.transpileModule(code, {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    }).outputText;
const load = () => {
    const compiled = compileScript(parse(source).descriptor, {
        id: 'switch',
        inlineTemplate: true,
    }).content;
    const module = { exports: {} };
    runInNewContext(transpile(compiled), {
        exports: module.exports,
        module,
        require: (name) =>
            name === '@/lib/utils'
                ? { cn: (...c) => c.flat().filter(Boolean).join(' ') }
                : require(name),
    });

    return module.exports.default;
};
const html = (props) =>
    renderToString(createSSRApp({ render: () => h(load(), props) }));

test('Switch renders aria-checked, the word and the success track when on', async () => {
    const out = await html({ modelValue: true, label: 'Doctor check' });
    assert.match(out, /role="switch"/);
    assert.match(out, /aria-checked="true"/);
    assert.match(out, /aria-label="Doctor check"/);
    assert.match(out, /bg-success/);
    assert.match(out, />On</);
});

test('Switch renders off, a custom word, a disabled state and can hide the word', async () => {
    const off = await html({
        modelValue: false,
        label: 'x',
        offWord: 'Archived',
    });
    assert.match(off, /aria-checked="false"/);
    assert.match(off, />Archived</);
    assert.doesNotMatch(off, /bg-success/);
    assert.match(await html({ modelValue: false, disabled: true }), /disabled/);
    assert.doesNotMatch(
        await html({ modelValue: true, hideWord: true }),
        /switch-word/,
    );
});

test('Switch emits update:modelValue with the opposite value only when enabled', () => {
    assert.match(source, /if \(!props\.disabled\)/);
    assert.match(source, /emit\('update:modelValue', !props\.modelValue\)/);
});
