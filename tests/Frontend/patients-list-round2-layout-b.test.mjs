import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Redesign round 2 (owner, 9 Dec 2026, layout B): the Patients list gets the dark island, the pills under the search
// and today's patients as a slim strip.
const page = readFileSync(
    new URL('../../resources/js/pages/Patient/Index.vue', import.meta.url),
    'utf8',
);

test('a dark island at the right end of the view tabs row holds Merge requests, Create patient and Register visit', () => {
    const start = page.indexOf('data-testid="patients-island"');
    const island = page.slice(start, page.indexOf('</nav>', start));

    assert.ok(start > page.indexOf('<nav'));
    assert.match(
        island,
        /ml-auto[^"]*rounded-\[26px\] bg-\[#1c1c1e\][^"]*dark:bg-\[#2c2c2e\]/,
    );
    assert.match(
        island,
        /v-if="canSeeMergeRequests"\s+href="\/patient-merges"/,
    );
    assert.match(island, /v-if="canCreate"[\s\S]*href="\/patients\/create"/);
    assert.match(
        island,
        /v-if="canRegisterVisit"[\s\S]*href="\/registration\/create"/,
    );
    // Register visit shows once.
    assert.equal(page.match(/href="\/registration\/create"/g)?.length, 1);
});

test('the search box comes first with Search inside it, and the search type pills sit below', () => {
    const form = page.slice(page.indexOf('<form'), page.indexOf('</form>'));

    assert.ok(
        form.indexOf('placeholder="Enter at least 3 characters"') <
            form.indexOf('id="patient-search-type"'),
    );
    assert.match(
        form,
        /placeholder="Enter at least 3 characters"\s*\/><Button\s+type="submit"\s+class="absolute/,
    );
});

test("today's patients are a strip of chips shown only when someone is on today's boards, and the page is full width", () => {
    assert.match(page, /v-if="today && today\.length"/);
    assert.match(page, /data-testid="patient-today"/);
    assert.doesNotMatch(page, /<aside/);
    assert.doesNotMatch(page, /border-dashed/);
});
