import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    'resources/js/pages/PanelPriceChanges/Index.vue',
    'utf8',
);
const routes = readFileSync('routes/web.php', 'utf8');
const nav = readFileSync(
    'app/Domain/Access/ClinicManagementNavigation.php',
    'utf8',
);

test('the page offers Propose only to proposers and keeps the approver rules', () => {
    assert.match(page, /<Dialog\s+v-if="canPropose"/);
    assert.match(page, /v-if="canPropose"\s+type="button"/);
    assert.match(page, /You proposed this\. Someone else must decide\./);
    assert.match(page, /v-if="canApprove && !row\.mine"/);
    assert.match(page, /This will take effect now, at\s+approval\./);
});

test('the propose button stays off until everything is filled and says what is missing', () => {
    for (const line of [
        'Pick a Panel to continue.',
        'Pick a charge to continue.',
        'Choose today or a later date.',
        'Enter the agreement reference, 3 to 120 characters.',
    ]) {
        assert.ok(page.includes(line), line);
    }

    assert.match(page, /:disabled="!canSubmit"/);
    assert.match(page, /Large change\. Check the agreement reference\./);
    assert.match(
        page,
        /Plain text, 3 to 120 characters\. Do not enter patient details\./,
    );
});

test('reject needs a reason before it can be confirmed, and no request carries the reference text elsewhere', () => {
    assert.match(page, /rejectReason === ''/);
    assert.doesNotMatch(page, /localStorage|sessionStorage/);
});

test('routes and the Clinic Management row use the two Panel price permissions', () => {
    assert.match(
        routes,
        /permission:panel\.prices\.propose\.organisation,panel\.prices\.approve\.organisation/,
    );
    assert.match(nav, /'Panel price changes'/);
    assert.doesNotMatch(routes, /panel-price-changes[^\n]*return back/);
});

test('every row shows the size of the change and a start that has passed, and each action asks in a pop-up', () => {
    assert.match(page, /data-testid="row-change"/);
    assert.match(page, /Start has passed: takes effect at approval\./);
    assert.equal(page.match(/<OperationalConfirmDialog/g)?.length, 3);
    assert.match(page, /open\?\.kind === 'reject'/);
});

test('a Panel with no price list yet says the list is created when someone else approves', () => {
    assert.match(page, /This Panel has no price list yet\./);
    assert.match(page, /It is created when someone\s+else approves this\./);
});
