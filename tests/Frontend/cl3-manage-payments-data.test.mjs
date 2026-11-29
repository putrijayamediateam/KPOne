import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const workspace = read('resources/js/components/billing/BillingWorkspace.vue');
const list = read('resources/js/components/billing/InvoiceActivityList.vue');

// CL3 (demo ManagePayments): the strip and the inline activity list on Manage payments only.
test('the Manage payments strip adds posted and reversed receipts and counts the refunds this person may decide', () => {
    assert.match(
        workspace,
        /v-if="manage && billing\.invoice"\s+class="grid grid-cols-2 gap-2 sm:grid-cols-4"\s+data-testid="manage-strip"/,
    );
    assert.match(workspace, /receivedSen: sum\('posted'\)/);
    assert.match(workspace, /reversedSen: sum\('reversed'\)/);
    assert.match(workspace, /refund\.state === 'waiting' && refund\.canDecide/);
    assert.match(
        workspace,
        /dueNowSen: props\.billing\.invoice\?\.state\.due_now \?\? 0/,
    );
});

test('the inline activity reads the same read-only endpoint as the drawer, for the active branch only', () => {
    assert.match(
        workspace,
        /<InvoiceActivityList\s+v-if="manage && billing\.invoice"\s+:context="billing\.activity"/,
    );
    assert.match(
        list,
        /props\.context\.branchId !== page\.props\.branchContext\?\.active\?\.id/,
    );
    assert.match(
        list,
        /expected_branch_id: String\(props\.context\.branchId\)/,
    );
    assert.match(list, /requestJson<InvoiceActivityPage>/);
    assert.doesNotMatch(list, /router\.(post|put|patch|delete)|useForm/);
});
