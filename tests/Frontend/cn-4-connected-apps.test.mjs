// CN-4: the Connected apps page.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('Connected apps disconnects through its own route behind a destructive confirm that says Claude may still list KPJaya', () => {
    const page = read('resources/js/pages/Agents/ConnectedApps.vue');

    assert.match(page, /router\.delete\(/);
    assert.match(
        page,
        /\/agents\/connected-apps\/\$\{encodeURIComponent\(app\.clientId\)\}/,
    );
    assert.match(page, /OperationalConfirmDialog/);
    assert.match(page, /destructive\b/);
    assert.match(page, /may still list KPJaya as connected until it next asks/);
});

test('Connected apps shows the empty state, the switched-off note, "Not asked yet" and a closed questions list', () => {
    const page = read('resources/js/pages/Agents/ConnectedApps.vue');

    assert.match(page, /then allow it on the KPJaya screen that\s+opens/);
    assert.match(page, /The connector is switched off on this server\./);
    assert.match(page, /Not asked yet/);
    assert.match(page, /<details class=/);
    assert.doesNotMatch(page, /<details[^>]* open/);
});

test('Connected apps returns focus to the page heading after a disconnect and uses 44 px targets', () => {
    const page = read('resources/js/pages/Agents/ConnectedApps.vue');

    assert.match(page, /heading\.value\?\.focus\(\)/);
    assert.match(page, /min-h-11/);
});

test('the Agents page links to Connected apps only when the person may connect, and the consent page points to it', () => {
    // Page review (owner, 8 Dec 2026): the link is the hub's Connected apps tab, shown only with the connect permission.
    assert.match(
        read('resources/js/components/agents/AgentHub.vue'),
        /href: '\/agents\/connected-apps',\s*show: has\('ai_connector\.use\.organisation'\)/,
    );
    assert.match(
        read('resources/views/connector/authorize.blade.php'),
        /agents\.connected-apps[\s\S]*Connected apps<\/a> in KPJaya, or disconnect KPJaya in the app/,
    );
});

test('while the connector is switched off the empty state does not invite connecting, and the Agents link is a hub tab', () => {
    const page = read('resources/js/pages/Agents/ConnectedApps.vue');
    const hub = read('resources/js/components/agents/AgentHub.vue');

    assert.match(
        page,
        /Connecting is not available until the connector is switched on\./,
    );
    assert.match(page, /v-if="connectorEnabled"/);
    assert.match(
        hub,
        /<Link[\s\S]*v-for="tab in tabs"[\s\S]*:href="tab\.href"/,
    );
    assert.match(hub, /label: 'Connected apps'/);
});

test('the Agents header button is 44 px tall below 1024 px', () => {
    assert.match(
        read('resources/js/pages/Agents/Index.vue'),
        /variant="outline"\s+class="max-lg:min-h-11"/,
    );
});
