import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const source =
    read('resources/js/pages/HR/Leave.vue') +
    read('resources/js/composables/hr/useLeavePage.ts');
// Owner, 28 Dec 2026: the team's requests are one table and one pop-up beside the page.
const list = read('resources/js/components/hr/leave/RequestList.vue');
const dialog = read('resources/js/components/hr/leave/RequestDialog.vue');
const template = parse(source).descriptor.template.content;
const roster = read('resources/js/pages/HR/Roster.vue');

test('HR-2a leave page compiles with one page header, the requests and the calendar on one page', () => {
    assert.deepEqual(
        compileTemplate({
            id: 'hr-leave',
            source: template,
            filename: 'Leave.vue',
        }).errors,
        [],
    );
    assert.equal((template.match(/<PageHeader/g) ?? []).length, 0);
    assert.match(template, /data-test="hr-leave"/);
    assert.match(template, /<h1[^>]*>\s*Leave\s*<\/h1>/);
    assert.match(
        template,
        /Apply\s+for\s+leave\s+and\s+see\s+your\s+balance\.\s+Someone\s+else\s+approves\s+each\s+request\./,
    );

    // The team's requests and the calendar have no tabs of their own; a person's own leave opens from My Employment.
    assert.match(template, /<RequestList\s+v-if="leave\.approvals"/);
    assert.match(template, /<section\s+v-if="calendar"/);
    assert.match(template, /:own="leave\.tab === 'my'"/);

    assert.match(
        template,
        /class="flex w-full flex-col gap-4 px-4 py-4 md:px-5"/,
    );
    assert.doesNotMatch(source, /MySyarikat/);
});

test('empty states and toasts use the agreed wording', () => {
    assert.match(template, /title="Leave is not set up yet\."/);
    assert.match(
        template,
        /description="Ask HR to add the leave types for the clinic\."/,
    );
    assert.match(template, /title="No leave requests yet\."/);
    assert.match(list, /'Nothing waiting for you\.'/);
    assert.match(template, /Do not write medical details here\./);
    assert.match(
        template,
        /For example, the MC serial number\. HR checks the\s+paper copy\./,
    );
});

test('shared components only: tables on wide screens, cards on phones, confirm dialogs, no browser confirm', () => {
    assert.match(template, /<OperationalTable/);
    assert.match(template, /<OperationalConfirmDialog/);
    // Owner, 28 Dec 2026: pop-ups, not side panels; the tables turn into cards on a phone (`fit`).
    assert.doesNotMatch(source, /<Sheet|ui\/sheet/);
    assert.match(template, /:class="statusChip\[r\.status\]"/);
    assert.match(template, /label="My leave requests"[\s\S]{0,80}\sfit\s/);
    assert.match(list, /\sfit\s/);
    assert.match(template, /class="hidden lg:block"/);
    assert.match(template, /lg:hidden/);
    assert.doesNotMatch(source, /window\.confirm|\balert\(/);
    assert.match(template, /min-h-11/);
});

test('tokens only, no palette colours that need a dark style', () => {
    assert.doesNotMatch(
        template,
        /\b(bg|text|border)-(white|black|slate|gray|zinc|red|amber|pink|rose|green|emerald|yellow|blue)-\d*/,
    );
});

test('every apply field has a connected label and the evidence field shows only for types that need it', () => {
    for (const id of [
        'apply-type',
        'apply-start',
        'apply-end',
        'apply-reason',
    ]) {
        assert.match(template, new RegExp(`<Label for="${id}"`), id);
        assert.match(template, new RegExp(`id="${id}"`), id);
    }

    assert.match(template, /v-if="chosenType\?\.evidenceNeeded"/);
    assert.match(template, /v-if="chosenType\?\.allowHalfDays"/);
    assert.match(source, /idempotency_key: applyKey\.value/);
});

test('approve asks for "Evidence seen" and reject or manager cancel need a reason', () => {
    assert.match(template, /<Label for="evidence-seen">Evidence seen<\/Label>/);
    assert.match(template, /<Label for="action-reason">Reason \*<\/Label>/);
    assert.match(
        source,
        /Tick "Evidence seen" after checking the paper copy\./,
    );
    assert.match(source, /action\.key = crypto\.randomUUID\(\)/);
});

test('the team calendar and the roster show "On leave" only, never the leave type', () => {
    const calendar = template.slice(
        template.indexOf('<!-- Team calendar -->'),
        template.indexOf('<!-- Settings -->'),
    );
    assert.doesNotMatch(calendar, /\.type\b/);
    assert.match(calendar, /On leave/);
    assert.match(roster, /data-test="on-leave-chip"/);
    assert.match(roster, /'On leave \(half day\)'/);
    assert.match(
        roster,
        /On leave: \{\{ onLeave\(day\.date\)\.join\(', '\) \}\}/,
    );
});

test('Daniel: one button in a row; the decision itself is in the dialog', () => {
    // Owner, 28 Dec 2026 (prototype): Approve on the row and in the pop-up both open the same question first.
    assert.match(template, /@approve="openAction\('approve', \$event\)"/);
    assert.match(template, /@approve="openAction\('approve', requestRow\)"/);
    assert.match(template, /@reject="openAction\('reject', requestRow\)"/);
    assert.equal((list.match(/<Button\s/g) ?? []).length, 2);
    assert.match(dialog, /@click="emit\('reject'\)"/);
    assert.match(
        template,
        // One outline button a row; Confirm and Reject are in its pop-up (owner, 28 Dec 2026).
        /:class="HR_ROW"[\s\S]{0,200}@click="checking = e"/,
    );
    assert.match(source, /confirm: 'Approve leave'/);
    assert.equal((template.match(/<CalendarCheck/g) ?? []).length, 2);
});

test('Daniel: the calendar fits the page and its cells have names', () => {
    assert.match(
        template,
        /Leave for \$\{branchName\}, \$\{calendar\.monthLabel\}/,
    );
    // Stage 3: the month fits at 1366 with fixed day columns, so names no longer need to stick (TABLE-RULE).
    assert.match(template, /class="w-full table-fixed text-sm"/);
    assert.match(source, /half day' : 'on leave'/);
    assert.match(template, /aria-live="polite"/);
    assert.match(template, /data-test="entitlement-cards"/);
    assert.match(template, /:for="`ent-\$\{t\.id\}-\$\{role\.value\}`"/);
    assert.match(source, /rejected: HR_CHIP\.grey/);
});
