import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

// HR-10a letters (HR-PLAN 20.3; owner, 2026-11-10).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const files = {
    page: 'resources/js/pages/HR/Letters.vue',
    form: 'resources/js/components/hr/notices/LetterForm.vue',
    letter: 'resources/js/pages/HR/Letter.vue',
    records: 'resources/js/pages/HR/Records.vue',
};
const source = Object.fromEntries(
    Object.entries(files).map(([k, p]) => [k, read(p)]),
);
// The request logic moved into composables shared with Version 2; the source is the file plus its composable.
source.records += read('resources/js/composables/hr/useRecordsPage.ts');
const template = (key) => parse(source[key]).descriptor.template.content;
const script = (key) =>
    parse(source[key]).descriptor.scriptSetup.content +
    (key === 'page'
        ? read('resources/js/composables/hr/useLettersPage.ts')
        : '');

test('the new pages and the changed page compile', () => {
    for (const [key, path] of Object.entries(files)) {
        assert.deepEqual(
            compileTemplate({ id: key, source: template(key), filename: path })
                .errors,
            [],
            path,
        );
    }
});

test('issuing shows the server preview first, then Issue letter; nothing is sent', () => {
    const form = template('form');
    const code = script('page');
    assert.match(code, /fetch\('\/hr\/letters\/preview'/);
    // Continue asks the server; Issue letter is offered only beside the server's own text.
    assert.match(form, /@submit\.prevent="loadPreview"/);
    assert.match(
        script('form'),
        /const reviewing = computed\(\(\) => preview\.text !== null\)/,
    );
    assert.match(
        form,
        /<template v-if="reviewing">[\s\S]*data-test="letter-issue-save"[\s\S]*<template v-else>/,
    );
    assert.match(code, /expected_template_version: preview\.version/);
    // The fields are gone while the server's text shows; Back clears it.
    assert.match(form, /<form\s+v-if="!reviewing"/);
    assert.match(form, /@click="preview\.text = null"/);
    // No sending of any kind: no messages route is called from this page.
    assert.doesNotMatch(code, /\/hr\/messages|mailto:|wa\.me/);
});

test('void is destructive with a reason; given and retire confirm; only allowed staff files are offered', () => {
    const page = template('page');
    assert.match(page, /title="Void this letter\?"[\s\S]{0,400}destructive/);
    assert.match(page, /labelledby="void-reason-label"/);
    assert.match(page, /title="Record when it was given"/);
    assert.match(page, /cancel-label="Keep template"/);
    assert.match(script('page'), /\.filter\(\(w\) => w\.refusal === null\)/);
});

test('templates list the fields KPJaya fills and say an adviser approves each one', () => {
    const page = template('page');
    assert.match(page, /adviser approve each template before real use\./);
    assert.match(page, /Fields KPJaya fills: \{\{ fields \}\}/);
    assert.match(page, /\{details\} is only for warning and show-cause/);
});

test('the printed letter is a frozen copy, white on paper, with status banners and signature lines', () => {
    const letter = template('letter');
    assert.match(letter, /print:bg-white print:text-black/);
    assert.match(letter, /data-test="letter-status-banner"/);
    assert.match(script('letter'), /REPLACED: this letter was replaced/);
    assert.match(script('letter'), /VOID: this letter was voided/);
    assert.match(script('letter'), /Tandatangan dan cop klinik/);
    assert.match(letter, /class="print:hidden"|print:hidden/);
    assert.match(read('resources/js/app.ts'), /case name === 'HR\/Letter':/);
});

test('My HR details links to your letters', () => {
    assert.match(template('records'), /v-if="lettersMine"/);
    assert.match(template('records'), /href="\/hr\/letters"/);
    assert.match(source.records, /lettersMine\?: number;/);
});

test('Daniel round 1: given state, the "…" menu below 1024 px, the closing line, 30 mm stamp space, a real page margin', () => {
    const page = template('page');
    // HR rebuild (owner, 31 Dec 2026): the state is on the letter's pop-up; Replace and Void are quiet links in it.
    assert.match(script('page'), /'Not given yet'/);
    assert.match(page, /data-test="letter-given-state"/);
    assert.match(page, /data-test="letter-replace"/);
    assert.match(page, /data-test="letter-void"/);
    assert.match(page, /for="tpl-title-bm">Malay title \*/);
    const letter = template('letter');
    assert.match(letter, /data-test="letter-closing"/);
    assert.match(script('letter'), /closing: 'Yang benar,'/);
    assert.match(letter, /h-\[30mm\]/);
    assert.match(letter, /max-w-\[210mm\]/);
    assert.match(letter, /min-h-screen/);
    // @page sits outside @media print, so the 15 mm margin always applies to printed pages.
    assert.match(
        source.letter,
        /<style>\s*\/\*[^*]*\*\/\s*@page \{\s*size: A4;\s*margin: 15mm;/,
    );
});

test('an appointment letter has its own form: the staff file fills it and the pay is typed', () => {
    assert.match(template('page'), /@click="startIssue\(null, true\)"/);
    assert.match(
        template('form'),
        /<template v-if="issue\.appointment">[\s\S]*id="issue-pay"/,
    );
    assert.match(script('page'), /type: 'appointment',\s*job_title:/);
    assert.match(script('page'), /issue\.job_title = w\.position \?\? ''/);
    assert.match(
        read('resources/js/components/hr/records/StaffFileMore.vue'),
        /&type=appointment/,
    );
});
