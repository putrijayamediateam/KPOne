import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) => readFileSync(p, 'utf8');
const link = read('resources/js/components/BackLink.vue');

// Owner, 29 Nov 2026: one back button for the whole app.
test('BackLink is a bordered pill in the brand blue with an arrow, label and href', () => {
    assert.match(link, /rounded-full border border-primary/);
    assert.match(link, /text-primary/);
    assert.doesNotMatch(link, /border-border|text-muted/);
    assert.match(link, /<ArrowLeft/);
    assert.match(link, /defineProps<\{ href: string; label: string/);
    assert.match(link, /max-lg:min-h-11/);
});

test('the pages that had their own back variants now use BackLink', () => {
    const pages = [
        'Dispensary/Show',
        'Dispensary/Completed',
        'Dispensary/ReturnsToCheck',
        'Dispensary/DoctorChecks',
        'Dispensary/Review',
        'Clinical/Show',
        'Clinical/Review',
        'Clinical/HistoryShow',
        'Registration/Show',
        'Registration/Edit',
        'Registration/Create',
        'RegistrationReview/Show',
        'Billing/Invoice',
        'Billing/Review',
        'Billing/Family',
        'Visits/History',
        'Pricing/PriceCheck',
        'Pricing/PriceHistory',
        'Staff/Show',
        'Patient/Show',
        'RegistrationReview/Index',
    ];

    for (const page of pages) {
        const source = read(`resources/js/pages/${page}.vue`);
        assert.match(
            source,
            /import BackLink from '@\/components\/BackLink\.vue'/,
            page,
        );
        assert.match(source, /<BackLink\b/, page);
    }

    assert.match(
        read('resources/js/components/billing/BillingWorkspace.vue'),
        /<BackLink\b/,
    );
});

test('every Inventory page that links back to its parent uses BackLink, never a ghost link', () => {
    for (const name of readdirSync('resources/js/pages/Inventory')) {
        const source = read(`resources/js/pages/Inventory/${name}`);
        assert.doesNotMatch(
            source,
            /<ActionLink[^>]*variant="ghost"[^>]*>\s*<ArrowLeft/,
            name,
        );
    }
});

test("the back button is never placed in a page header's actions", () => {
    for (const page of [
        'Staff/Show',
        'Pricing/PriceCheck',
        'Pricing/PriceHistory',
        'Billing/Family',
    ]) {
        const source = read(`resources/js/pages/${page}.vue`);
        const header = source.slice(
            source.indexOf('<PageHeader'),
            source.indexOf('</PageHeader>'),
        );
        assert.doesNotMatch(header, /BackLink/, page);
        assert.ok(
            source.indexOf('<BackLink') < source.indexOf('<PageHeader'),
            page,
        );
    }
});
