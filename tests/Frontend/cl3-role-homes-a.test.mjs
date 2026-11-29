import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');

test('My day shows the branch tiles, the approvals desk and Branch watch only when the server sent them', () => {
    assert.match(
        page,
        /v-if="branchTiles\.length"[\s\S]*?data-test="day-branch-today"/,
    );
    assert.match(page, /v-if="desk"[\s\S]*?data-test="day-desk"/);
    assert.match(
        page,
        /v-if="watchRows\.length"[\s\S]*?data-test="day-branch-watch"/,
    );
});

test('the approvals desk only links to the desk of each source and decides nothing', () => {
    assert.match(page, /Approvals on your desk/);
    assert.match(
        page,
        /You never decide[\s\S]*?something you recorded yourself/,
    );
    const desk = page.slice(
        page.indexOf('id="day-desk"'),
        page.indexOf('id="day-watch"'),
    );
    assert.doesNotMatch(
        desk,
        /<button|router\.(post|put|patch|delete)|useForm/,
    );
});

test('each branch tile and watch row is built from a figure the server already computed', () => {
    for (const key of [
        'patientsToday',
        'averageWait',
        'cashYesterday',
        'lowStock',
        'staffOnShift',
        'notReady',
    ]) {
        assert.ok(page.includes(key), `${key} is read`);
    }
});

test('the approvals count is shown once: the strip tile and Waiting for me give way to the desk, and the branch card has no approvals tile', () => {
    assert.doesNotMatch(page, /approvalsWaiting/);
    assert.match(page, /if \(props\.waiting && !props\.desk\)/);
    assert.match(page, /v-if="waiting && !desk"/);
    const desk = page.slice(
        page.indexOf('id="day-desk"'),
        page.indexOf('id="day-watch"'),
    );
    assert.match(desk, /href="\/approvals"/);
    assert.match(desk, /Open Approvals &amp; tasks/);
});
