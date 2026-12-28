import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// PNL-MED-2 (owner, 15 Dec 2026): Panel lines matched once to our medicines, and the lookup across Panels.
const read = (path) => readFileSync(path, 'utf8');

test('the Panel claims hub has a Medicine lookup tab behind the Panel work permission', () => {
    const tabs = read('resources/js/components/panel/PanelHubTabs.vue');
    assert.match(
        tabs,
        /key: 'lookup',\s+label: 'Medicine lookup',\s+href: '\/panel-medicines',\s+show: has\('panel\.work\.view\.branch'\)/,
    );
});

// Billing and Panel page 9 (owner, 28 Dec 2026): the match page is the prototype's pop-up over the lists, so the tab bar is behind it.
test('the match pop-up has the progress, suggestions and a picker, and saves with the lock version', () => {
    const page = read('resources/js/pages/PanelMedicineLists/Match.vue');
    assert.match(page, /<BoardDialogFrame :close-href="url"/);
    assert.match(page, /<MedicineLists v-bind="behind" backdrop \/>/);

    for (const tab of ['to_match', 'matched', 'not_medicine']) {
        assert.ok(page.includes(`value: '${tab}'`), tab);
    }

    assert.match(page, /v-if="can\.match"/);
    assert.ok(!page.includes('DesignLookSwitch'));
    assert.match(page, /data-testid="match-island"/);
    assert.match(page, /data-testid="match-pane"/);
    assert.match(page, /data-testid="suggestion"/);
    assert.match(page, /data-testid="medicine-picker"/);
    assert.match(page, /lock_version: line\.lockVersion/);
    assert.match(page, /\/panel-medicine-lists\/medicines\?q=/);
});

test('the list page links to matching once a sheet is uploaded', () => {
    const page = read('resources/js/pages/PanelMedicineLists/Show.vue');
    assert.match(
        page,
        /v-if="uploaded\.length > 0"\s+:href="`\/panel-medicine-lists\/\$\{list\.id\}\/match`"/,
    );
});

test('the Look up card compares Panels in one table, on Medicine lookup and on Medicine lists', () => {
    const page = read('resources/js/pages/PanelMedicineLists/Lookup.vue');
    assert.match(page, /<PanelHubTabs hub="claims" current="lookup" \/>/);
    assert.match(page, /<PanelMedicineLookupCard/);
    assert.match(
        read('resources/js/pages/PanelMedicineLists/Index.vue'),
        /<PanelMedicineLookupCard/,
    );
    const card = read(
        'resources/js/components/panel/PanelMedicineLookupCard.vue',
    );
    assert.match(card, /data-testid="lookup-table"/);
    assert.match(card, /data-testid="lookup-missing"/);
    assert.match(card, /lowest price limit/);
    assert.match(card, /data-testid="lookup-unmatched"/);
});
