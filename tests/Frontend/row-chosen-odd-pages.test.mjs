// Owner, 9 Dec 2026 (option 2): the chosen row in a list uses row-chosen and a semibold name. These are the pages the
// odd-pages review switched; pill counts on Merge requests are solid blue on every tab.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(
        new URL(`../../resources/js/pages/${p}`, import.meta.url),
        'utf8',
    ).replace(/\s+/g, ' ');

for (const page of [
    'HR/Memos.vue',
    'HR/Records.vue',
    'HR/Letters.vue',
    'ClinicianCredentials/Index.vue',
    'Patient/MergeRequests.vue',
    'PublicCheckInLinks/Index.vue',
    'Triage/View.vue',
    // Billing/CashClosings.vue left this list on 24 Dec 2026: End of day's day table tints the chosen day like the
    // prototype (Billing and Panel build, page 4).
]) {
    test(`${page}: the chosen row is row-chosen with a semibold name`, () => {
        const src = read(page);
        assert.match(src, /'row-chosen/);
        assert.match(src, /'font-semibold'/);
    });
}

test('HR Credentials: the pinned name cell keeps a solid card under the row-chosen tint and bar', () => {
    const src = read('HR/Credentials.vue');
    assert.match(
        src,
        /'bg-card shadow-\[inset_0_0_0_999px_color-mix\(in_srgb,var\(--accent-blue\)_8%,transparent\)\]/,
    );
    assert.match(src, /before:bg-accent-blue/);
});

test('Merge requests: every tab count is a solid blue badge', () => {
    const src = read('Patient/MergeRequests.vue');
    assert.match(
        src,
        /class="rounded-full bg-primary px-1.5 py-px text-\[11px\] font-semibold text-primary-foreground tabular-nums" >\{\{ option.count \}\}/,
    );
    assert.doesNotMatch(src, /'bg-card text-muted-foreground'/);
});

test('Dispensing and Returns to check use segmented tabs (solid blue counts, sliding pill)', () => {
    for (const page of [
        'Dispensary/Index.vue',
        'Dispensary/ReturnsToCheck.vue',
    ]) {
        assert.match(read(page), /<OperationalTabs variant="segmented"/);
    }
});
