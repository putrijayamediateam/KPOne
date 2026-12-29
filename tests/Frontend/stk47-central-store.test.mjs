import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Inventory/CentralStore.vue');
const panel = read(
    'resources/js/components/inventory/InventoryOperationsPanel.vue',
);
const inventory = read('resources/js/pages/Inventory/Index.vue');
const myDay = read('resources/js/pages/MyDay/Index.vue');
const template = (source) => source.slice(source.indexOf('<template>'));
// The source without comments, so a note such as "no cost" never counts as code.
const code = page.replace(/<!--[\s\S]*?-->|\/\/[^\n]*/g, '');

// STK-47 and STK-60 (design note STK-47-60-DESIGN.md revision 2 with Daniel's conditions).
test('STK-47: "This week" sits in the Request day card, before the tables', () => {
    const body = template(page);
    // UI parity (owner, 20 Dec 2026): the prototype has no view pills; the store's own stock opens from the Central store column.
    assert.ok(
        body.indexOf('This week') <
            body.indexOf('aria-label="Send to branches"'),
    );
    assert.match(page, /href="\/inventory\/central-store\?tab=store"/);

    assert.match(page, /'Not sent yet'/);
    assert.match(page, /`Sent \$\{card\.sentOn\}/);
    // The card tone comes from the server: success, neutral before the request day, warning on and after; never red.
    assert.match(page, /tone: 'success' \| 'neutral' \| 'warning';/);
});

test('STK-47: cover reads in words with a dot, and zero use says "No use in 90 days"', () => {
    assert.match(
        page,
        /return `No use in \$\{props\.store\.lookBackDays\} days`;/,
    );
    assert.match(page, /return 'Less than 1 week';/);
    assert.match(page, /status="cover"\s+:tone="row\.coverTone"/);
    assert.match(page, /tabular-nums/);
});

test('STK-47: no cost or value on the page', () => {
    // Ref `.value` aside, no field named for cost, value, price or sen is read.
    assert.doesNotMatch(
        code,
        /\.\w+(Cost|Value|Price|Sen)\b|\.(cost|price)\w*/,
    );
    assert.doesNotMatch(code, /\bRM\b|valuation/i);
});

// Page 50 (owner pick B, 9 Dec 2026, assertion change approved): store and branch stock are one line a medicine
// instead of a 1024 px matrix with cards below; each branch reads "388 of level 350".
test('STK-47: branch stock is one line a medicine, each branch against its level, and "Below level" in words', () => {
    // UI parity (owner, 18 Dec 2026): branch stock is the prototype's "Send to branches" table, a column per branch.
    assert.match(page, /aria-label="Send to branches"/);
    assert.match(page, /v-for="branch in store\.branchStock\.branches"/);
    assert.match(page, /<ul class="text-sm" aria-label="Store stock">/);
    // UI parity (owner, 20 Dec 2026): the level shows on hover; "has N days" under the suggested number.
    assert.match(page, /`has \$\{cell\.days\} days`/);
    assert.match(
        page,
        /`\$\{trimQuantity\(cell\.usable\)\} of level \$\{trimQuantity\(cell\.level\)\}`/,
    );
});

test('STK-47: requests to the store are links only, grouped by branch', () => {
    const requests = page.slice(
        page.indexOf('aria-label="Requests from branches"'),
    );
    assert.match(requests, /v-for="group in store\.requests"/);
    // Page 50 (owner pick B, 9 Dec 2026, assertion change approved): the whole row opens the request.
    // Page 10 (23 Dec 2026, changed assertion for her OK): Open shows when the row has no action of its own.
    assert.match(
        requests,
        /<Link\s+v-if="\s*!row\.canDispatch &&\s+!row\.canDecide\s*"\s+:href="row\.href"/,
    );
    // Page 10 (owner, 22 Dec 2026, changed assertion for her OK): Approve and Reject on the row, through the
    // existing stock request routes, only where the server says the viewer may decide.
    assert.match(page, /v-if="row\.canDecide"/);
    assert.match(
        page,
        /`\/inventory\/stock-requests\/\$\{row\.publicId\}\/\$\{action\}`/,
    );
});

test('STK-60: the request-day sheet has weekday radios, the sentence and one Save', () => {
    assert.match(page, /Request day: \{\{ store\.requestDay\.name \}\}/);
    // Page 50 (owner pick C, 8 Dec 2026): Change sits on the request-day tile in the blue card, not in the header.
    assert.match(
        page,
        /v-if="store\.canChangeDay"[\s\S]{0,200}data-testid="central-store-change-day"/,
    );
    assert.match(page, /type="radio"\s+name="request_weekday"/);
    assert.match(
        page,
        /This only reminds and warns\. It never blocks a\s+request\./,
    );
    assert.equal([...page.matchAll(/>Save<\/Button/g)].length, 1);
    assert.doesNotMatch(code, /cut-off|cutoff|type="time"/i);
    assert.match(page, /lock_version: props\.store\.settingLockVersion/);
    assert.match(page, /idempotency_key: form\.key/);
});

test('STK-60: the off-day warning is a warning wash at the top of the request form and never disables Submit', () => {
    const form = panel.slice(panel.indexOf('id="store-request"'));
    assert.ok(
        form.indexOf('data-testid="store-off-day-warning"') <
            form.indexOf('Source location'),
    );
    assert.match(panel, /border-warning\/25 bg-warning-wash/);
    assert.match(
        panel,
        /The store's request day is \$\{props\.storeDay\.dayName\}\. You can still send this; the store may pack it with next \$\{props\.storeDay\.dayName\}'s requests\./,
    );
    assert.match(panel, /<Button type="submit" :disabled="busy">Send request</);
    assert.doesNotMatch(panel, /:disabled="[^"]*storeOffDayWarning/);
});

test('STK-60: the reminder shows in info tone with one outline link on Inventory and My day', () => {
    for (const source of [inventory, myDay]) {
        assert.match(source, />Start a store request<\/(Button|Link)/);
        assert.match(source, /<Info/);
    }

    assert.match(myDay, /border-info\/25 bg-info-wash/);
    // Page 44 (owner pick C, 8 Dec 2026): on the Stock page the reminder is a line inside the blue card.
    assert.match(
        inventory,
        /data-testid="stock-hero"[\s\S]*data-testid="store-request-reminder"/,
    );

    assert.match(inventory, /v-if="storeDay\?\.reminder"/);
    // Menu 2 (15 Dec 2026): the button opens the request form on Transfer stock; My day links there too.
    assert.match(inventory, /@click="startStoreRequest"/);
    assert.match(
        inventory,
        /router\.visit\('\/inventory\/transfers#store-request'\)/,
    );
    assert.match(panel, /defineExpose\(\{ openStoreRequest \}\);/);
    assert.match(myDay, /v-if="storeReminder"/);
    // The CA Supervisor's My day home is the RoleHome frame, so the reminder sits there.
    const day = template(myDay);
    const reminder = day.indexOf('data-test="my-day-store-reminder"');
    assert.ok(day.indexOf('<RoleHome') < reminder);
    assert.ok(reminder < day.indexOf('<div v-else class="space-main is-day">'));
    assert.match(myDay, /style="order: -1; grid-column: 1 \/ -1"/);
});

test('STK-47: the Central store link shows only to warehouse holders', () => {
    assert.match(
        panel,
        // UI parity (owner, 19 Dec 2026): On the way is itself a Central store pill, so the link hides there.
        /v-if="canViewCentralStore && !transferTable"\s+href="\/inventory\/central-store"/,
    );
    assert.match(panel, /:id="`stock-request-\$\{row\.publicId\}`"/);
});

test('STK-47: the 100-request cap says how many more, and store holds are explained', () => {
    assert.match(page, /v-if="store\.requestsMore > 0"/);
    assert.match(
        page,
        /Showing the 100 oldest open requests, and\s+\{\{ store\.requestsMore \}\} more\./,
    );
    assert.match(
        page,
        /A batch held at a branch still\s+counts as usable here, because branch holds don't apply\s+at the store\./,
    );
});
