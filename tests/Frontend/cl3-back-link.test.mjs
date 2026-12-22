import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) => readFileSync(p, 'utf8');
const link = read('resources/js/components/BackLink.vue');

// Owner, 29 Nov 2026: one back button for the whole app.
// Page review (owner, 7 Dec 2026): design C, a round brand-blue arrow button whose destination shows on hover.
test('BackLink is a round brand-blue arrow button that names where it goes on hover, with label and href', () => {
    assert.match(link, /rounded-full border border-primary\/35/);
    assert.match(link, /text-primary/);
    assert.doesNotMatch(link, /border-border|text-muted/);
    assert.match(link, /<ArrowLeft/);
    assert.match(link, /:aria-label="text"/);
    assert.match(
        link,
        /<TooltipContent side="bottom">\{\{ text \}\}<\/TooltipContent>/,
    );
    assert.match(link, /defineProps<\{ href: string; label: string/);
    assert.match(link, /max-lg:size-11/);
});

test('the pages that had their own back variants now use BackLink', () => {
    const pages = [
        'Dispensary/Show',
        'Dispensary/Completed',
        'Dispensary/ReturnsToCheck',
        'Dispensary/DoctorChecks',
        'Dispensary/Review',
        // Clinical/Show left (owner, 21 Dec 2026): the prototype's written "← Back to the queue board" link.
        'Clinical/Review',
        'Clinical/HistoryShow',
        'Registration/Show',
        // RegistrationReview/Show left (owner, 22 Dec 2026, rebuild page 5): a prototype pop-up with a × close.
        'Billing/Invoice',
        'Billing/Review',
        'Visits/History',
        'Pricing/PriceHistory',
        'Staff/Show',
        // Patient/Show left (owner, 22 Dec 2026, rebuild page 7): the prototype's Patients tabs, no back button.
        'RegistrationReview/Index',
        // Page review B4 (4 Dec 2026): the clinical document pages.
        'MedicalCertificates/Index',
        'Referrals/Index',
        'Attendance/Index',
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
    for (const page of ['Staff/Show', 'Pricing/PriceHistory']) {
        const source = read(`resources/js/pages/${page}.vue`);
        const header = source.slice(
            source.indexOf('<PageHeader'),
            source.indexOf('</PageHeader>'),
        );
        // Page review (owner, 7 Dec 2026), design C: in the header's back slot on the title line, never in its actions.
        assert.match(header, /<template #back>\s*<BackLink\b/, page);
        assert.doesNotMatch(
            header.slice(header.indexOf('<template #actions>')),
            /<BackLink\b/,
            page,
        );
    }
});
