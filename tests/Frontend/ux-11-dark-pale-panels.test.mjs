import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// UX-11 (design debt DD-08): the Staff pages drew pale palette
// backgrounds (bg-emerald-100, bg-amber-100/70 and similar) with no dark style, so they stayed
// as light panels in dark mode. They now use the theme tokens, which work in both themes.
const files = [
    // Settings rebuild (owner, 31 Dec 2026): Staff is one page; its details and forms are components.
    'resources/js/pages/Staff/Index.vue',
    'resources/js/components/staff/StaffBody.vue',
    'resources/js/components/staff/StaffForm.vue',
];
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('UX-11: no pale palette background without a dark style on the Staff pages', () => {
    for (const file of files) {
        const source = read(file);

        for (const match of source.matchAll(/"([^"]*)"|'([^']*)'|`([^`]*)`/g)) {
            const classes = match[1] ?? match[2] ?? match[3] ?? '';

            if (
                /(?<![\w:-])bg-(?:[a-z]+-(?:50|100)(?:\/\d+)?|white)\b/.test(
                    classes,
                )
            ) {
                assert.match(classes, /dark:/, `${file}: ${classes}`);
            }
        }
    }
});

test('UX-11: Staff assignment badges use the theme tokens', () => {
    const badge = read('resources/js/components/staff/StaffBody.vue');
    assert.match(badge, /StatusBadge/);
    assert.match(badge, /tone="success"\s+label="Primary"/);
    assert.match(badge, /tone="neutral"/);
    assert.match(badge, /a\.state === 'future' \? 'Upcoming' : 'Ended'/);
});
