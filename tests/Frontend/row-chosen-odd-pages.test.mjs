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
    // HR/Memos.vue left (owner, 31 Dec 2026): one table with a pop-up; the chosen row is checked in hr-memos-layout-b.
    // HR/Records.vue left (owner, 29 Dec 2026): its list is StaffFilesFrame.vue, checked in hr-records-layout-b.
    // HR/Letters.vue left (owner, 31 Dec 2026): one table with a pop-up; the chosen row is checked in hr-letters-layout-b.
    // ClinicianCredentials/Index.vue left (owner, 29 Dec 2026, HR page 10): one table with a pop-up, no chosen row.
    // Patient/MergeRequests.vue left (owner, 22 Dec 2026, rebuild page 7): two tables with Compare, no chosen row.
    // PublicCheckInLinks/Index.vue left (Settings rebuild (owner, 31 Dec 2026)): one card per branch, no chosen row.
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

// Merge requests: every tab count is a solid blue badge. Left (owner, 22 Dec 2026, rebuild page 7): the page has no
// count tabs; the Patients header's pill counts are solid blue (#006ae0).

test('Dispensing and Returns to check use segmented tabs (solid blue counts, sliding pill)', () => {
    for (const page of [
        'Dispensary/Index.vue',
        'Dispensary/ReturnsToCheck.vue',
    ]) {
        assert.match(read(page), /<OperationalTabs variant="segmented"/);
    }
});
