// Ctrl+K quick search (owner, 9 Dec 2026): find any page from the side menu by typing a few letters.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { stripTypeScriptTypes } from 'node:module';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const lib = await import(
    `data:text/javascript;base64,${Buffer.from(
        stripTypeScriptTypes(read('resources/js/lib/quickSearch.ts')),
    ).toString('base64')}`
);

const areas = [
    {
        key: 'inventory',
        title: 'Procurement & Inventory',
        href: '/inventory',
        sections: [
            {
                title: 'Stock',
                links: [
                    { title: 'Stock', href: '/inventory' },
                    { title: 'Stock movement summary', href: '/reports/stock' },
                ],
            },
        ],
    },
    {
        key: 'hr',
        title: 'Human Capital',
        href: '/hr',
        sections: [
            {
                title: 'Pay',
                links: [
                    { title: 'Payroll', href: '/hr/payroll' },
                    { title: 'My payslips', href: '/hr/payslips' },
                ],
            },
        ],
    },
];

test('entries come only from the menu the server sent, each page once', () => {
    const entries = lib.buildEntries(areas, [
        { title: 'Profile', href: '/settings/profile' },
    ]);

    assert.deepEqual(
        entries.map((e) => e.href),
        [
            '/inventory',
            '/reports/stock',
            '/hr/payroll',
            '/hr/payslips',
            '/hr',
            '/settings/profile',
        ],
    );
    assert.equal(entries.at(-1).group, 'My account');
});

test('a title that starts with the text ranks first; every word must match the title or its area', () => {
    const entries = lib.buildEntries(areas);

    assert.deepEqual(
        lib.rankEntries(entries, 'pay').map((e) => e.title),
        ['Payroll', 'My payslips'],
    );
    assert.deepEqual(
        lib.rankEntries(entries, 'stock sum').map((e) => e.title),
        ['Stock movement summary'],
    );
    assert.deepEqual(
        lib.rankEntries(entries, 'human pay').map((e) => e.title),
        ['Payroll', 'My payslips'],
    );
    assert.deepEqual(lib.rankEntries(entries, 'zzz'), []);
    assert.equal(lib.rankEntries(entries, '  ').length, entries.length);
});

test('the shell opens it from Ctrl+K or ⌘K and from a search button on the rail and the phone header', () => {
    const rail = read('resources/js/components/shell/WorkspaceRail.vue');
    const search = read('resources/js/components/shell/QuickSearch.vue');

    assert.match(
        search,
        /\(event\.metaKey \|\| event\.ctrlKey\) && event\.key\.toLowerCase\(\) === 'k'/,
    );
    assert.match(
        rail,
        /data-test="quick-search-rail"[\s\S]{0,80}@click="quickSearchOpen = true"/,
    );
    assert.match(
        rail,
        /data-test="quick-search-bar"[\s\S]{0,80}@click="quickSearchOpen = true"/,
    );
    assert.match(
        rail,
        /<QuickSearch\s+v-model:open="quickSearchOpen"\s+:areas="areas"/,
    );
    // the typed text never goes into a URL; a pick is an ordinary page visit
    assert.match(search, /router\.visit\(href, \{ viewTransition: true \}\)/);
    assert.doesNotMatch(search, /\?q=|query=|search=/);
});

test('patient search picks the existing search type and sends nothing under 3 characters', () => {
    assert.equal(lib.patientSearchType('al'), null);
    assert.equal(lib.patientSearchType('KP-000123'), 'patient_number');
    assert.equal(lib.patientSearchType('kp-12'), 'patient_number');
    assert.equal(lib.patientSearchType('900101-14-5555'), 'nric');
    assert.equal(lib.patientSearchType('900101145555'), 'nric');
    assert.equal(lib.patientSearchType('012-345 6789'), 'phone');
    assert.equal(lib.patientSearchType('Trial Patient'), 'name');
    assert.equal(lib.patientSearchType('ab12'), null);
});

test('patients come from POST /patients/search only for people who may search, and the text stays out of the URL', () => {
    const rail = read('resources/js/components/shell/WorkspaceRail.vue');
    const search = read('resources/js/components/shell/QuickSearch.vue');

    assert.match(
        rail,
        /:patient-search="workspace\?\.navigation\?\.patientRecords === true"/,
    );
    assert.match(search, /if \(!props\.patientSearch \|\| type === null\)/);
    assert.match(
        search,
        /fetch\('\/patients\/search', \{\s+method: 'POST'[\s\S]{0,400}body: JSON\.stringify\(\{ query: text\.trim\(\), search_type: type \}\)/,
    );
    assert.match(
        search,
        /href: `\/patients\/\$\{encodeURIComponent\(row\.patientNumber\)\}`/,
    );
    assert.match(search, /row\.identifier\.maskedValue/);
    assert.doesNotMatch(search, /mobile_phone|normalized_value/);
});

// Billing page 11 (owner, 28 Dec 2026)
test('bills and claims join the same box from POST /billing-search, only for people who may open them', () => {
    const rail = read('resources/js/components/shell/WorkspaceRail.vue');
    const search = read('resources/js/components/shell/QuickSearch.vue');

    assert.equal(lib.billingSearchable('ab'), false);
    assert.equal(lib.billingSearchable('7'), true);
    assert.equal(lib.billingSearchable(' KPI-1 '), true);
    assert.match(
        rail,
        /:billing-search="workspace\?\.navigation\?\.billingSearch === true"/,
    );
    assert.match(
        search,
        /if \(!props\.billingSearch \|\| !billingSearchable\(text\)\)/,
    );
    assert.match(
        search,
        /fetch\('\/billing-search', \{\s+method: 'POST'[\s\S]{0,400}body: JSON\.stringify\(\{ query: text\.trim\(\) \}\)/,
    );
});
