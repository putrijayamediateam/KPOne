import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/MyDay/Index.vue');
const role = read('resources/js/components/spaces/RoleHome.vue');

test('MYDAY-PORT-3: the HR, Administrator and office homes use the demo frame', () => {
    assert.match(page, /if \(props\.staffHome\) \{/);
    assert.match(page, /if \(!props\.directorHome\) \{\s*return 'office';/);

    for (const title of [
        'HR at a glance',
        'HR desk',
        'Read today',
        'To read',
        'Clinic totals',
        'Shortcuts',
    ]) {
        assert.ok(role.includes(title), title);
    }
});

test('MYDAY-PORT-3: the Director keeps the dashboard and gains its lower row', () => {
    assert.match(page, /<DirectorDashboard\s+v-if="directorHome"/);
    assert.match(page, /data-test="director-lower"/);

    for (const title of [
        'Needs your approval',
        'Clinic right now',
        'To review',
    ]) {
        assert.ok(page.includes(title), title);
    }
});
