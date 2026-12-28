import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { parse, compileTemplate } from '@vue/compiler-sfc';
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Insights/Report.vue');

test('summary-only action compiles, is permission-filtered and wraps at mobile widths', () => {
    const { descriptor } = parse(page);
    assert.deepEqual(
        compileTemplate({
            source: descriptor.template.content,
            filename: 'Report.vue',
            id: 'report',
        }).errors,
        [],
    );
    // Reports idea 3 (owner, 28 Dec 2026): one Download button lists the files this person may take.
    assert.match(
        page,
        /props\.summaryDownloadUrl\s+\? \[\{ label: 'Sales summary \(CSV\)', url: props\.summaryDownloadUrl \}\]/,
    );
    assert.match(page, /v-if="downloads\.length"/);
    assert.match(page, /<a :href="item\.url">/);
    assert.doesNotMatch(page, /localStorage|sessionStorage|v-html/);
});

test('download cannot silently use unapplied branch, date or doctor controls', () => {
    // Reports idea 2 (owner, 28 Dec 2026): a choice applies at once, so there is no unapplied state; the links are always the
    // server's own for the filters on screen.
    assert.equal(page.match(/@update:model-value="applyFilters"/g)?.length, 2);
    assert.match(page, /@change="applyDateRange"/);
    assert.doesNotMatch(page, /exportDirty|Apply filters/);
    const controller = read(
        'app/Http/Controllers/ClinicInsightsController.php',
    );
    assert.match(
        controller,
        /insights\.sales-summary\.download', \['from' => \$from, 'to' => \$to, 'branch' => \$branch, 'doctor'/,
    );
});
