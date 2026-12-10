import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// DD-44: Bills to collect uses the full page width like every staff page (owner, 3 Dec 2026), not a fixed
// 1600 px container; its 1,120 px table still fits.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Billing/PayLaterCollections.vue',
        import.meta.url,
    ),
    'utf8',
);

test('DD-44: Bills to collect runs at the standard page width', () => {
    // Owner, 8 Dec 2026: lg:px-8 like the other three collect-and-close pages, so switching pills does not shift it.
    assert.match(
        page,
        /<main class="w-full space-y-4 px-4 py-6 md:px-6 lg:px-8">/,
    );
    assert.doesNotMatch(page, /max-w-\[1600px\]/);
    // Page 39 (layout C, owner 2026-12-08): the 1,120 px table became soft rows, so there is no minimum width.
    assert.doesNotMatch(page, /min-width=/);
});
