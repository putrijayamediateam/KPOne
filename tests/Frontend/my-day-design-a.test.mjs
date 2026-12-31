import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) => readFileSync(p, 'utf8');
const page = read('resources/js/pages/MyDay/Index.vue');
const card = read('resources/js/components/MyDayNow.vue');
const list = read('app/Domain/DepartmentSpace/MyDayList.php');

test('My day is To do now, the branch card, My routine and My week', () => {
    for (const word of ['To do now', 'My routine', 'My week', '<MyDayNow']) {
        assert.ok(page.includes(word), word);
    }

    assert.match(page, /Nothing is waiting for you\./);
});

test('every row has one outlined button to the page that does the work, and nothing is decided here', () => {
    assert.match(page, /v-for="row in todo"/);
    assert.match(page, /<Link :href="row\.href"/);
    assert.doesNotMatch(page, /router\.(post|put|patch|delete)|useForm/);
    assert.doesNotMatch(card, /router\.|useForm/);
});

test('Clock in is a button only: nothing opens the camera by itself', () => {
    assert.match(page, /@click="press\(\)"/);
    assert.equal((page.match(/\bpress\(/g) ?? []).length, 1);
});

test('the hero keeps the shift line and the time worked so far', () => {
    assert.match(page, /data-test="my-day-shift"/);
    assert.match(page, /role="progressbar"/);
    assert.match(page, /label: 'Duration'/);
});

test('every icon the server names is drawn', () => {
    const named = [
        ...list.matchAll(/row\((?:'[^']*'|[^,]+), '([a-z]+)', /g),
    ].map((m) => m[1]);
    assert.ok(named.length > 15);

    for (const icon of new Set([...named, 'claim', 'follow'])) {
        assert.match(page, new RegExp(`^    ${icon}: [A-Z]`, 'm'), icon);
    }
});

test('the figures refresh, the routine someone is typing in does not', () => {
    const only = page.slice(page.indexOf('useLiveRefresh(['));

    for (const key of ['todo', 'now', 'today', 'room', 'mmc']) {
        assert.ok(only.slice(0, only.indexOf(']);')).includes(`'${key}'`));
    }

    assert.ok(!only.slice(0, only.indexOf(']);')).includes("'routine'"));
});

test('the approvals number is on the menu row; the name shows it only when the menu is folded', () => {
    const rail = read('resources/js/components/shell/WorkspaceRail.vue');
    assert.equal(
        (rail.match(/v-if="collapsed && approvalCount > 0"/g) ?? []).length,
        2,
    );
});

test('the old role home cards are gone', () => {
    for (const name of ['RoleHome', 'CaHome', 'NextThings', 'WorkCards']) {
        assert.ok(!existsSync(`resources/js/components/spaces/${name}.vue`));
    }
});
