import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Reports hub (owner, 8 Dec 2026, layout A): the reports as sliding page tabs under one "Reports" header.
const read = (path) =>
    readFileSync(
        new URL(`../../resources/js/${path}`, import.meta.url),
        'utf8',
    );
const nav = read('components/reports/ReportNav.vue');
const pages = [
    'pages/Reports/BranchReport.vue',
    'pages/Reports/BillingDetail.vue',
];

test('ReportNav is the standard page tabs, in the owner order, filtered by permission', () => {
    assert.match(nav, /<SlidingPill remember="reports" \/>/);
    assert.match(nav, /prefetch/);
    assert.match(
        nav,
        /:aria-current="isCurrent\(tab\.href\) \? 'page' : undefined"/,
    );
    assert.match(nav, /permissions\.value\.includes\(tab\.permission\)/);
    const labels = [...nav.matchAll(/label: '([^']+)'/g)].map((m) => m[1]);
    assert.deepEqual(labels, [
        'Daily summary',
        'Receipt detail',
        'Invoice detail',
        'Panel summary',
        'Panel invoices',
        'Stock movement',
        'Stock value',
    ]);
});

test('both report pages use one Reports header with the tabs and no empty placeholder cards', () => {
    for (const path of pages) {
        const page = read(path);
        const flat = page.replace(/\s+/g, ' ');
        assert.match(
            page,
            /import \{ PageHeader \} from '@\/components\/ui\/page-header';/,
            path,
        );
        assert.match(
            flat,
            /<PageHeader title="Reports"[^>]*(\/>|>.*?<\/PageHeader\s*>) <ReportNav \/>/,
            path,
        );
        assert.doesNotMatch(
            page,
            /Your recent runs|Your downloads|min-\[1760px\]|#e0457f/,
            path,
        );
    }
});

test('Panel invoices is reached from Reports with ?via=reports and still marked current there', () => {
    assert.match(nav, /href: '\/panel-invoices\?via=reports'/);
    assert.match(
        nav,
        /const isCurrent = \(href: string\) => href\.split\('\?'\)\[0\] === here\.value;/,
    );
});

test('Stock value is reached from Reports with ?via=reports', () => {
    assert.match(nav, /href: '\/inventory\/stock-value\?via=reports'/);
});
