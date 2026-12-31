import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) => readFileSync(p, 'utf8');
const menu = read('resources/js/components/UserMenuContent.vue');
const page = read('resources/js/pages/Spaces/Show.vue');
const css = read('resources/css/space-shell-layout.css');
const clock = read('resources/js/composables/useClockShortcut.ts');

// NAV-3 (owner, 15 Dec 2026, option A): the own pages are in the side panel, so the menu no longer lists them; it keeps
// Clock in, My profile and Sign out (owner, 29 Dec 2026: Security is part of My profile). The server list still feeds the approvals count.
test('DS-12 and NAV-3: the account menu keeps Clock in, then My profile and Sign out, and lists no own pages', () => {
    assert.match(menu, /page\.props\.workspace\?\.accountMenu/);
    assert.doesNotMatch(menu, /v-for="link in accountMenu\?\.links/);
    assert.match(menu, /data-test="clock-shortcut-row"/);
    assert.match(menu, /My profile/);
    assert.doesNotMatch(menu, /settings\/security|clinic-management/);
    assert.match(menu, /data-test="logout-button"/);
    assert.match(menu, /max-lg:min-h-11/);
});

test('DS-12: Me is no longer a nav item and the You heading is gone', () => {
    assert.doesNotMatch(page, /\['You', \['me'\]\]/);
    assert.match(page, /Me lives in the account menu/);
});

test('DS-12: the name shows beside the avatar only from 1024 px', () => {
    assert.match(
        css,
        /@media \(max-width: 1023px\)[\s\S]*\.space-account > div[\s\S]*display: none/,
    );
});

test('DS-12: the shortcut reads the attendance state and opens the camera dialog; it never sends to Attendance and never posts a press', () => {
    assert.match(clock, /clock-state/);
    assert.doesNotMatch(clock, /router\.visit\(ATTENDANCE\)/);
    assert.doesNotMatch(
        clock,
        /router\.post|clock-in|clock-out|crypto\.randomUUID/,
    );
});

test('NAV-3: Clock in is the blue pill, the side panel has no Return to workspace and the approvals count still reads the server list', () => {
    assert.match(menu, /rounded-full bg-primary/);
    const rail = read('resources/js/components/shell/WorkspaceRail.vue');
    assert.doesNotMatch(rail, /Return to workspace/);
    assert.match(
        read('resources/js/composables/useApprovalCount.ts'),
        /accountMenu\?\.links\.some/,
    );
});

test('NAV-3 option C: in the open side panel the account rows slide open above the name; the folded panel keeps the menu', () => {
    const rail = read('resources/js/components/shell/WorkspaceRail.vue');
    const account = read('resources/js/components/shell/ShellAccount.vue');
    assert.match(rail, /<template v-if="!collapsed">\s*<ShellAccount/);
    assert.match(rail, /data-test="shell-account-toggle"/);
    assert.match(rail, /:aria-expanded="accountOpen"/);
    assert.match(rail, /<DropdownMenu v-else>/);
    assert.match(account, /grid-rows-\[1fr\]/);
    assert.match(account, /:inert="!open \|\| undefined"/);
    assert.match(account, /motion-reduce:transition-none/);

    for (const row of [
        /data-test="clock-shortcut-row"/,
        /:href="edit\(\)"/,
        /data-test="logout-button"/,
        /retireAuthenticationHistoryForLogout\(router\)/,
    ]) {
        assert.match(account, row);
    }

    assert.doesNotMatch(account, /settings\/security|clinic-management/);
});
