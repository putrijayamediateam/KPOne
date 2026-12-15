import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// PNL-MED-1 (owner, 15 Dec 2026): each Panel's monthly medicine list, uploaded as CSV and approved by someone else.
const read = (path) => readFileSync(path, 'utf8');

test('the Panel setup hub has a Medicine lists tab behind the Panel price permissions', () => {
    const tabs = read('resources/js/components/panel/PanelHubTabs.vue');
    assert.match(
        tabs,
        /key: 'medicines',\s+label: 'Medicine lists',\s+href: '\/panel-medicine-lists',\s+show: has\(\s+'panel\.prices\.propose\.organisation',\s+'panel\.prices\.approve\.organisation',\s+\)/,
    );
});

test('the list page starts a list and offers the nine sheet templates', () => {
    const page = read('resources/js/pages/PanelMedicineLists/Index.vue');
    assert.match(page, /<PanelHubTabs hub="setup" current="medicines" \/>/);
    assert.match(page, /data-testid="start-list"/);
    assert.match(page, /v-if="can\.propose"/);
    assert.match(page, /\/panel-medicine-lists\/templates\/\$\{sheet\.key\}/);
    // Whole-row click opens the list.
    assert.match(page, /after:absolute after:inset-0/);
});

test('one list shows what changed and only offers the steps the server allows', () => {
    const page = read('resources/js/pages/PanelMedicineLists/Show.vue');

    for (const flag of [
        'can.upload',
        'can.submit',
        'can.withdraw',
        'can.decide',
        'can.discard',
    ]) {
        assert.ok(page.includes(flag), flag);
    }

    assert.match(page, /forceFormData: true/);
    assert.match(page, /value: 'added',\s+label: 'Added'/);
    assert.match(page, /value: 'changed',\s+label: 'Changed'/);
    assert.match(page, /value: 'removed',\s+label: 'Removed'/);
    assert.match(page, /data-testid="missing-sheets"/);
    assert.match(page, /You prepared this list\./);
    assert.match(page, /lock_version: props\.list\.lockVersion/);
});
