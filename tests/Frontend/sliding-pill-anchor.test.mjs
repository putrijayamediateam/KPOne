// A group with its own :class (the hub rows' fade) loses kp-sliding when Vue re-patches its class list; the pill then
// floated at the page's top-left after a resize (Inventory session, 9 Dec 2026). SlidingPill puts the class back.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const pill = readFileSync(
    new URL(
        '../../resources/js/components/ui/sliding-pill/SlidingPill.vue',
        import.meta.url,
    ),
    'utf8',
);

test('SlidingPill restores kp-sliding when Vue rewrites the group class list', () => {
    assert.match(
        pill,
        /anchor = new MutationObserver\(\(\) => \{\s+if \(box\.value && group && !group\.classList\.contains\('kp-sliding'\)\) \{\s+group\.classList\.add\('kp-sliding'\);/,
    );
    assert.match(
        pill,
        /anchor\.observe\(group, \{ attributes: true, attributeFilter: \['class'\] \}\)/,
    );
    assert.match(pill, /anchor\?\.disconnect\(\);/);
});
