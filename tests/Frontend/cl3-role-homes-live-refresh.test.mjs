import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { refreshBlocked } from '../../resources/js/lib/liveRefreshGuard.ts';

const fakeDoc = ({ hidden = false, layer = null, focused = null } = {}) => ({
    hidden,
    querySelector: () => layer,
    activeElement:
        focused === null
            ? null
            : {
                  matches: (selector) =>
                      selector.split(',').some((part) => {
                          const tag = part.trim().replace(/\[.*$/, '');

                          return tag === focused;
                      }),
              },
});

test('the live refresh does not run while a person is typing', () => {
    assert.equal(refreshBlocked(fakeDoc({ focused: 'input' })), true);
    assert.equal(refreshBlocked(fakeDoc({ focused: 'textarea' })), true);
    assert.equal(refreshBlocked(fakeDoc({ focused: 'select' })), true);
});

test('the live refresh does not run while a menu or dialog is open, or the tab is hidden', () => {
    assert.equal(refreshBlocked(fakeDoc({ layer: {} })), true);
    assert.equal(refreshBlocked(fakeDoc({ hidden: true })), true);
});

test('the live refresh runs when nothing is being edited', () => {
    assert.equal(refreshBlocked(fakeDoc()), false);
    assert.equal(refreshBlocked(fakeDoc({ focused: 'button' })), false);
});

test('the live refresh cannot steal scroll, focus or the routine box: it uses reload, skips the routine props and reads the guard', () => {
    const live = readFileSync(
        'resources/js/composables/useLiveRefresh.ts',
        'utf8',
    );
    const day = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');
    assert.match(live, /router\.reload\(/);
    assert.match(live, /refreshBlocked\(document\)/);
    assert.doesNotMatch(live, /router\.(visit|get|post)\(/);
    assert.doesNotMatch(live, /\.focus\(|scrollTo|scrollIntoView/);
    const only = day.slice(
        day.indexOf('useLiveRefresh(['),
        day.indexOf(']);', day.indexOf('useLiveRefresh([')),
    );
    assert.doesNotMatch(only, /routine/);
});

test('hero links and shortcuts: each hero link follows its permission and Shortcuts drops what the hero already links', () => {
    const php = readFileSync(
        'app/Domain/DepartmentSpace/MyDayPage.php',
        'utf8',
    );
    assert.match(
        php,
        /can\('visits\.view\.branch'\) && \$actor->can\('visits\.create\.branch'\)/,
    );
    assert.match(php, /'My queue'/);
    // Owner, 29 Nov 2026: no shortcut into a department space any more (My day replaces them).
    assert.doesNotMatch(php, /spaces\.show/);
});

test('the leave Apply is a real link with an arrow, 44 px high on a phone, beside (not inside) the tile link', () => {
    const meHome = readFileSync(
        'resources/js/components/spaces/MeHome.vue',
        'utf8',
    );
    const css = readFileSync('resources/css/space-shell-layout.css', 'utf8');
    assert.match(meHome, /class="me-tile-apply"[\s\S]*?<ArrowRight/);
    assert.match(
        css,
        /max-width: 639px\) \{\s*\.space-shell \.me-tile-apply \{\s*min-height: 44px/,
    );
});

test('For you shows an amber or red badge on a credential row, like Credentials due', () => {
    const day = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');
    assert.match(day, /v-if="f\.tone"/);
    assert.match(day, /'Expired'\s*:\s*'Expiring'/);
});
