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

test('Register visit keeps one card: type and priority side by side, coverage inside, the summary in the foot', () => {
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
    // Owner, 29 Dec 2026: no black bar; the summary, Cancel, then Register visit.
    assert.match(create.slice(summary - 200, summary), /class="form-foot"/);
});

test('Edit visit asks in the same order as Register visit and saves from the foot', () => {
    assert.ok(
        edit.indexOf('Visit reason · up to 5') <
            edit.indexOf('id="assigned-doctor-label"'),
    );
    assert.match(edit, /:chip-limit="4"/);
    const start = edit.indexOf('class="form-foot"');
    assert.ok(start > 0);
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

// Rebuild page 5 (owner, 22 Dec 2026, "sama mcm prototype"): the prototype has no dark islands on Check-in. The list
// is one card headed "Online Check-in Requests" with a green "Verify oldest" button; the review pop-up has a blue
// Start checking bar and the Accept button in its footer.
test('the Check-in requests tab is one prototype card with Verify oldest', () => {
    const table = read(
        'resources/js/components/registration/QrIntakeTable.vue',
    );
    const index = read('resources/js/pages/Registration/Index.vue');

    assert.ok(!table.includes('<Teleport'));
    assert.match(table, /Online Check-in Requests/);
    assert.match(table, /aria-label="Verify the oldest waiting form"/);
    assert.ok(!index.includes('registration-qr-island'));
});

test('the intake review pop-up has a Start checking bar, the wait chip and Accept in its footer', () => {
    const review = read('resources/js/pages/RegistrationReview/Show.vue');
    const start = review.indexOf('data-testid="intake-review-island"');
    const block = review.slice(start, review.indexOf('</div>', start));

    assert.ok(start > 0);
    assert.match(block, /@click="startReview"\s*>\s*Start checking/);
    assert.match(review, /· waiting \{\{ waited \}\}/);
    assert.match(review, /form="review-accept-form"/);
    assert.match(review, /:disabled="acceptance\.processing"/);
    assert.match(
        review,
        /if \(unsavedChanges\.value \|\| missing\.value\.length > 0\)/,
    );
    assert.match(review, /id="review-accept-form"/);
});
