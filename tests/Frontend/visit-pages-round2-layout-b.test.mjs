import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const show = read('resources/js/pages/Registration/Show.vue');
const create = read('resources/js/pages/Registration/Create.vue');
const edit = read('resources/js/pages/Registration/Edit.vue');
const picker = read('resources/js/components/visit/VisitReasonPicker.vue');
const island = /rounded-\[26px\] bg-\[#1c1c1e\][^"]*dark:bg-\[#2c2c2e\]/;

test('the Visit page has a dark island with where the visit is, its time in clinic and Edit', () => {
    const start = show.indexOf('data-testid="visit-island"');
    const block = show.slice(start - 40, show.indexOf('</div>', start));

    assert.ok(start > 0);
    assert.match(block, island);
    assert.match(block, /\{\{ islandStep \}\}/);
    assert.match(block, /\{\{ timeInClinic \}\} in clinic/);
    assert.match(block, /visits\/\$\{visit\.visitNumber\}\/edit/);
    assert.match(
        show,
        /visit\.visitType === 'otc'\s*\?\s*'OTC'\s*:\s*'Consultation'/,
    );
    assert.match(show, /visit\.doctor\?\.name \?\? 'No doctor'/);
    assert.doesNotMatch(show, /\?\? 'None'/);
});

test('Register visit keeps one card: type and priority side by side, coverage inside, the summary in the island', () => {
    assert.doesNotMatch(create, /Before you register/);
    assert.match(create, /v-for="option in priorityOptions"/);
    // Rebuild page 2 (owner, 21 Dec 2026): every quick reason chip shows, as in the prototype (no More fold).
    assert.doesNotMatch(create, /:chip-limit=/);
    assert.ok(
        create.indexOf('Priority') < create.indexOf('Visit Reason · up to 5'),
    );
    // Rebuild page 2 (owner, 21 Dec 2026): Coverage is the prototype's small bold label (a legend).
    assert.ok(
        create.indexOf('id="assigned-doctor-label"') <
            create.indexOf('>Coverage</legend>'),
    );
    const summary = create.indexOf('data-testid="register-visit-summary"');
    assert.match(create.slice(summary - 900, summary), island);
});

test('Edit visit asks in the same order as Register visit and saves from the island', () => {
    assert.ok(
        edit.indexOf('Visit reason · up to 5') <
            edit.indexOf('id="assigned-doctor-label"'),
    );
    assert.match(edit, /:chip-limit="4"/);
    const start = edit.indexOf('data-testid="edit-visit-island"');
    assert.match(edit.slice(start - 400, start), island);
    assert.match(edit.slice(start, start + 2000), />Save visit<\/Button/);
});

test('the reason picker folds quick chips behind More only when a limit is set, and a chosen reason stays visible', () => {
    assert.match(picker, /chipLimit\?: number/);
    assert.match(picker, /if \(!props\.chipLimit \|\| showAllChips\.value\)/);
    assert.match(picker, /\.\.\.props\.selected\.filter\(/);
    assert.match(picker, /More \(\$\{foldedChipCount\}\)/);
});

test('chosen sliding pills on the visit pages are never bold', () => {
    assert.match(edit, /lg:min-h-8\$\{on \? ' text-foreground' : ''\}/);
    // Rebuild page 2 (owner, 21 Dec 2026): Register visit's pills are the prototype's, every one 600 weight, chosen or not.
    assert.match(
        create,
        /font-semibold whitespace-nowrap [^`]*lg:min-h-8 \$\{on \? 'text-foreground' : 'text-muted-foreground hover:text-foreground'\}/,
    );
});

test('the Check-in requests tab carries its dark island under the view tabs row', () => {
    const table = read(
        'resources/js/components/registration/QrIntakeTable.vue',
    );
    const index = read('resources/js/pages/Registration/Index.vue');
    const start = table.indexOf(
        '<Teleport defer to="#registration-qr-island">',
    );

    assert.ok(start > 0);
    const block = table.slice(start, table.indexOf('</Teleport>', start));
    assert.match(block, island);
    assert.match(block, /\{\{\s*oldestLabel\s*\}\}/);
    assert.match(block, /aria-label="Verify the oldest waiting form"/);
    assert.match(block, /v-if="canCreate"/);
    assert.match(
        index,
        // Rebuild page 1 (owner, 21 Dec 2026): the view tabs are the prototype's pill group, so the island sits below.
        /v-if="isQrIntake && qrIntakes"\s+id="registration-qr-island"/,
    );
    assert.match(index, /:can-create="canCreate"/);
});

test('the intake review page has a dark island with the status, the wait and Start checking, then Accept', () => {
    const review = read('resources/js/pages/RegistrationReview/Show.vue');
    const start = review.indexOf('data-testid="intake-review-island"');
    const block = review.slice(start, review.indexOf('</header>', start));

    assert.ok(start > 0);
    assert.match(block, island);
    assert.match(block, /· waiting \{\{ waited \}\}/);
    assert.match(block, /@click="startReview"\s*>Start checking</);
    assert.match(block, /form="review-accept-form"/);
    assert.match(
        block,
        /:disabled="acceptance\.processing \|\| unsavedChanges"/,
    );
    assert.match(review, /id="review-accept-form"/);
});
