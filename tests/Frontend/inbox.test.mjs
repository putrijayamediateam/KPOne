import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (file) =>
    readFileSync(
        new URL(`../../resources/js/${file}`, import.meta.url),
        'utf8',
    );

test('Inbox opens from the side panel and the phone header, and the reminder is on every page with the panel', () => {
    const rail = read('components/shell/WorkspaceRail.vue');

    for (const part of [
        'data-inbox-trigger="rail"',
        'data-inbox-trigger="bar"',
        '<InboxPanel',
        '<ShiftReminder',
    ]) {
        assert.equal(rail.split(part).length, 2, part);
    }
});

test('Memos and SOPs stay reachable from the Inbox once they left the My Employment pills', () => {
    const rail = read('components/shell/WorkspaceRail.vue');

    for (const href of ['/hr/memos', '/hr/sops']) {
        assert.ok(rail.includes(`'${href}?tab=my'`), href);
    }

    assert.doesNotMatch(read('components/hr/HrHubTabs.vue'), /To read/);
    // A person's own letters sit beside My HR details (owner, 31 Dec 2026).
    assert.match(
        read('components/hr/HrHubTabs.vue'),
        /'training',\s*'letters',/,
    );
});
