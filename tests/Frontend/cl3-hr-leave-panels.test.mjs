import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Owner, 28 Dec 2026: the detail card is the request's pop-up, and the week's decisions are the Approved and Rejected lists.
const read = (name) =>
    readFileSync(`resources/js/components/hr/leave/${name}.vue`, 'utf8');
const list = read('RequestList');
const dialog = read('RequestDialog');

test('a waiting request shows the balance now, the cover on its days and when others were decided', () => {
    assert.match(dialog, /'Left now'[\s\S]{0,120}waiting\.value\.balanceNow/);
    assert.match(
        dialog,
        /'Left after this'[\s\S]{0,120}waiting\.value\.leftAfter/,
    );
    assert.match(dialog, /data-test="roster-on"/);
    assert.match(dialog, /Same role on the roster/);
    assert.match(dialog, /props\.row\.decidedOn/);
    assert.match(dialog, /row\.rosterBranch/);
    assert.match(list, /No request was rejected in the last 30 days\./);
});

test('a decided request cannot be decided again', () => {
    assert.match(
        list,
        /v-if="r\.status === 'pending'"[\s\S]{0,120}emit\('approve', r\)/,
    );
    assert.match(
        dialog,
        /<template v-if="waiting">[\s\S]*emit\('reject'\)[\s\S]*emit\('approve'\)[\s\S]*<template v-else>/,
    );
});
