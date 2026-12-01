import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/MyDay/Index.vue');
const role = read('resources/js/components/spaces/RoleHome.vue');
const frame = read('resources/js/components/spaces/CaHome.vue');
const card = read('resources/js/components/spaces/HomeCardView.vue');

test('MYDAY-PORT-1: the doctor, medical assistant and CA supervisor homes use the demo frame', () => {
    assert.match(page, /if \(props\.doctorHome\) \{\s*return 'doctor';/);
    assert.match(
        page,
        /props\.supervisorHome\.approvals === false \? 'ma' : 'sup'/,
    );
    assert.match(
        page,
        /<div v-else-if="roleHomeKey" class="space-main is-day is-ca">/,
    );
    assert.match(page, /<RoleHome\s+:role="roleHomeKey"/);

    for (const title of [
        'My patients right now',
        'Needs me now',
        'Approvals on your desk',
        'Branch watch',
        "'Now'",
    ]) {
        assert.ok(role.includes(title), title);
    }
});

test('MYDAY-PORT-1: the CA home draws as before; the shared frame only adds optional cards', () => {
    assert.match(
        frame,
        /const custom = computed\(\(\) => props\.mains !== undefined\);/,
    );
    assert.match(frame, /<template v-if="!custom">/);
    assert.match(frame, /props\.roleLabel \?\? 'Clinic assistant'/);
    // Not scoped, so HomeCardView shares the kpca- rules.
    assert.doesNotMatch(frame, /<style scoped>/);
});

test('MYDAY-PORT-1: role-home rows use outline buttons, so the clock stays the one filled button', () => {
    assert.doesNotMatch(card, /kpca-act/);
    assert.match(card, /kpca-soft-btn kpca-row-btn/);
});
