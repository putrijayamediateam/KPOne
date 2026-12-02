import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Owner wording decisions, 2 Dec 2026 (second round): Leave, Roster and Discipline headings.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8').replace(
        /\s+/g,
        ' ',
    );

test('Leave: the approvals list is "Waiting for your approval"', () => {
    const leave = read('resources/js/pages/HR/Leave.vue');

    assert.match(leave, /Waiting for your approval/);
    assert.doesNotMatch(leave, /Waiting for you </);
});

test('Roster: the week section is "Week planner", apart from "Planner by month"', () => {
    const roster = read('resources/js/pages/HR/Roster.vue');

    assert.match(roster, /id="planner-title" class="sr-only">Week planner</);
    assert.match(roster, /Planner by month/);
});

test('Discipline: "Open a disciplinary case" and "Decision"', () => {
    const list = read('resources/js/pages/HR/Discipline.vue');
    const page = read('resources/js/pages/HR/DisciplineCase.vue');

    assert.match(list, /Open a disciplinary case/);
    assert.doesNotMatch(list, /Open a case/);
    assert.match(list, /<h2[^>]*> Decision <\/h2>/);
    assert.match(page, /id="outcome-title"[^>]*>Decision</);
    assert.match(page, /<Label id="outcome-label">Decision<\/Label>/);
});
