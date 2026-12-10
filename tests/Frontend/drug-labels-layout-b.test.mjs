// Page review, page 28 (owner, 9 Dec 2026): layout B for the drug label preview, and Q2's address hint.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const labels = readFileSync(
    new URL('../../resources/js/pages/Dispensary/Labels.vue', import.meta.url),
    'utf8',
);
const flat = labels.replace(/\s+/g, ' ');

test('layout B: back link, the label pane and a side column with Print, the log, limits and helpful info', () => {
    assert.match(flat, /data-testid="label-back"/);
    assert.match(flat, /Back to dispensing/);
    assert.match(
        labels,
        /page\.url\.match\(\/\^\\\/dispensary\\\/\[\^\/\?#\]\+\/\)/,
    );
    assert.match(flat, /class="label-pane" data-testid="label-pane"/);
    assert.match(flat, /<aside class="print-toolbar label-side"/);
    assert.match(flat, /data-testid="label-ready"/);
    assert.match(flat, /rgba\(0,122,255,0\.16\)/);
    assert.match(flat, /<HelpfulInfo :about="helpAbout" :tips="helpTips" \/>/);
    assert.match(labels, /grid-template-columns: minmax\(0, 1fr\) 22rem;/);
    // The side column follows the label pane, and Print sits in the side column.
    assert.ok(
        labels.indexOf('class="label-pane"') < labels.indexOf('label-side'),
    );
    assert.ok(
        labels.indexOf('label-side') < labels.indexOf('Print current labels'),
    );
});

test('layout B: soft cards with no outline, and the long notes moved to helpful info', () => {
    assert.doesNotMatch(labels, /border: 1px solid var\(--border\)/);
    assert.doesNotMatch(labels, /border-destructive\/40/);
    assert.doesNotMatch(flat, /Each press of Print records/);
    assert.match(labels, /'Printing from the browser menu is not logged\.'/);
    assert.match(
        labels,
        /'Printing does not confirm dispensing or change stock\.'/,
    );
});

test('layout B: print still shows only the labels, with the grid undone', () => {
    const print = labels.slice(labels.indexOf('@media print'));
    assert.match(print, /\.label-layout,\s+\.label-pane \{\s+display: block;/);
    assert.match(print, /\.print-toolbar \{\s+display: none;/);
});

test('Q2: a too-long address keeps blocking and points to "Address on drug labels" in Business details', () => {
    assert.match(labels, /message\.startsWith\('Address:'\)/);
    assert.match(
        flat,
        /v-if="addressBlocked" data-testid="label-address-hint"/,
    );
    assert.match(
        flat,
        /Set a shorter "Address on drug labels" in Business details\./,
    );
    assert.match(
        flat,
        /Do not shorten clinical directions merely to fit a label\./,
    );
});
