import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/MyDay/Index.vue');
const role = read('resources/js/components/spaces/RoleHome.vue');

test('MYDAY-PORT-2: the money, stock and Panel homes use the demo frame', () => {
    assert.match(
        page,
        /const layout = props\.moneyHome\?\.layout \?\? props\.workHome\?\.layout;/,
    );

    for (const key of [
        "branch_manager: 'bm'",
        "finance: 'fin'",
        "account_assistant: 'aa'",
        "panel: 'panel'",
        "store: 'store'",
    ]) {
        assert.ok(page.includes(key), key);
    }

    for (const title of [
        'Needs your decision',
        'Waiting for you',
        'Money today',
        'Branch money and targets',
        'To record',
        'Panel work at',
        'Requests and orders',
        'Purchasing',
    ]) {
        assert.ok(role.includes(title), title);
    }
});
