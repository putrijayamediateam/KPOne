import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';

// Owner, 28 Dec 2026 ("baiki semua"): four Reports fixes.
const read = (path) =>
    readFileSync(
        new URL(`../../resources/js/pages/${path}`, import.meta.url),
        'utf8',
    ).replace(/\s+/g, ' ');

test('Stock value opened from Reports keeps the Reports tabs and its filters stay there', () => {
    const page = read('Inventory/StockValue.vue');
    assert.match(page, /<ReportNav v-if="via" \/>/);
    assert.equal(page.match(/, via \}"/g)?.length, 2);
});

test('Insights no longer says package sales or stock value do not exist', () => {
    for (const path of ['Insights/Today.vue', 'Insights/Report.vue']) {
        assert.doesNotMatch(read(path), /not supported|not recorded/i, path);
    }
});

test('Insights leaves the money tabs and cards out for people outside management', () => {
    const today = read('Insights/Today.vue');
    assert.match(today, /<SalesReconciliation v-if="seesSales"/);
    assert.match(today, /if \(!seesSales\) \{ return \[patients\]; \}/);

    const tabs = readFileSync(
        new URL(
            '../../resources/js/components/insights/InsightsTabs.vue',
            import.meta.url,
        ),
        'utf8',
    ).replace(/\s+/g, ' ');
    assert.match(tabs, /SALES = 'insights\.sales\.view\.organisation'/);
    assert.deepEqual(
        [
            ...tabs.matchAll(
                /label: '([^']+)', href: '[^']+', permission: SALES/g,
            ),
        ].map((m) => m[1]),
        ['Sales', 'Payments'],
    );
});

test('the filters chosen on one Insights tab go to the next, for the same person only', () => {
    const compile = (file, needs = {}) => {
        const out = ts.transpileModule(
            readFileSync(
                new URL(`../../resources/js/lib/${file}.ts`, import.meta.url),
                'utf8',
            ),
            { compilerOptions: { module: ts.ModuleKind.CommonJS } },
        ).outputText;
        const module = { exports: {} };
        new Function('module', 'exports', 'require', out)(
            module,
            module.exports,
            (name) => needs[name],
        );

        return module.exports;
    };
    const lib = compile('insights-filters', {
        vue: { reactive: (value) => value },
        './date-field': compile('date-field'),
    });
    assert.equal(
        lib.withInsightsChoice(1, '/insights/sales'),
        '/insights/sales',
    );
    lib.rememberInsightsChoice(1, {
        from: '2026-12-01',
        to: '2026-12-28',
        branch: 'CHERAS',
        doctor: '7',
    });
    assert.equal(
        lib.withInsightsChoice(1, '/insights/payments'),
        '/insights/payments?from=2026-12-01&to=2026-12-28&branch=CHERAS&doctor=7',
    );
    assert.equal(
        lib.withInsightsChoice(1, '/insights/inventory'),
        '/insights/inventory?from=2026-12-01&to=2026-12-28&branch=CHERAS',
    );
    assert.equal(
        lib.withInsightsChoice(2, '/insights/sales'),
        '/insights/sales',
    );

    for (const { make } of lib.PERIODS) {
        assert.ok(make().from <= make().to);
    }
});

test('Management Overview: one branch narrows every figure except the comparison of all branches', () => {
    const page = read('Insights/Overview.vue');
    const [, after] = page.split('const branches = computed(');
    const [narrowed, compared] = after.split('const radar = computed(');
    const [radar, rest] = compared
        .split('</script>')[0]
        .split('const target =');

    // The figures read the chosen branches; only the radar and the branch pills read them all.
    assert.equal(
        narrowed.match(/props\.overview\.branches/g)?.length,
        4,
        'the filter itself, the pills and the comparison dates',
    );
    assert.match(radar, /const rows = props\.overview\.branches;/);
    assert.doesNotMatch(rest, /props\.overview\.branches/);
    assert.match(
        page,
        /chosen\.value === null \? props\.overview\.organisationWaiting : \{\}/,
    );
});

test('Branch reports open with their figures on one shared period, and a newer choice replaces the one loading', () => {
    const page = read('Reports/BranchReport.vue');
    assert.doesNotMatch(page, /Run report/);
    assert.match(page, /void perform\(\);\s*\},\s*\{ immediate: true \}/);
    assert.match(page, /ownTurn = \+\+turn;\s*request\?\.abort\(\);/);
    assert.match(page, /:max-days="30"/);
    const filters = read('../lib/insights-filters.ts');
    // The period belongs to the person: another sign-in on the same browser starts again.
    assert.match(filters, /report\.userId === userId && report\.period/);
});

test('Daily summary keeps every server figure: each column is on the page', () => {
    const service = read(
        '../../../app/Domain/Shared/Services/DailySummaryReportService.php',
    );
    const figures = read('../components/reports/DailySummaryFigures.vue')
        .replaceAll('${R}', '(receipt date, MYR)')
        .replaceAll('${P}', '(payout date, MYR)');
    const columns = [
        ...service
            .match(/\$columns = \[(.*?)\];/)[1]
            .matchAll(/'([^']+MYR\))'/g),
    ].map((match) => match[1]);
    assert.equal(columns.length, 16);

    for (const column of columns) {
        assert.ok(figures.includes(column), column);
    }
});

test('Receipt and Invoice detail keep every server figure, and local times are not shifted', () => {
    const service = read(
        '../../../app/Domain/Shared/Services/TransactionReportService.php',
    );
    const receipts = read('../components/reports/ReceiptDetailTable.vue');

    for (const [, list] of service.matchAll(
        /(?:\$columns = \[|\$sums = \[)(.*?)\];/g,
    )) {
        for (const [, name] of list.matchAll(/'([^']+)'/g)) {
            assert.ok(receipts.includes(`'${name}'`), name);
        }
    }

    const invoices = read('../components/reports/InvoiceDetailTable.vue');

    for (const key of [
        'netSen',
        'receivedSen',
        'panelSen',
        'panelAdjustmentSen',
        'deferredSen',
        'dueSen',
    ]) {
        assert.match(invoices, new RegExp(`\\.${key}\\b`), key);
    }

    const source = ts
        .transpileModule(
            readFileSync(
                new URL(
                    '../../resources/js/lib/report-cells.ts',
                    import.meta.url,
                ),
                'utf8',
            ),
            { compilerOptions: { target: ts.ScriptTarget.ES2022 } },
        )
        .outputText.replace(/^import .*$/gm, '')
        .replaceAll('export ', '');
    const localTime = new Function(`${source}\nreturn localTime;`)();
    assert.equal(localTime('2026-12-28 00:05:00'), '12:05 AM');
    assert.equal(localTime('2026-12-28 12:30:59'), '12:30 PM');
    assert.equal(localTime('2026-12-28 17:36:02'), '5:36 PM');
});

test('Panel summary and Stock movement keep every server figure and right-align their numbers', () => {
    for (const [service, component, count] of [
        ['PanelSummaryReportService', 'PanelSummaryFigures', 24],
        ['StockMovementReportService', 'StockMovementTable', 10],
    ]) {
        const columns = [
            ...read(`../../../app/Domain/Shared/Services/${service}.php`)
                .match(/(?:\$columns = |'columns' => )\[(.*?)\]/)[1]
                .matchAll(/'([^']+)'/g),
        ]
            .map((match) => match[1])
            .filter((name) => name !== 'Panel');
        const source = read(`../components/reports/${component}.vue`);
        assert.equal(columns.length, count);

        for (const column of columns) {
            assert.ok(source.includes(`'${column}'`), column);
        }

        assert.match(source, /class="text-right whitespace-nowrap"/);
    }

    // A ref would wrap the chosen kind, so no pill would ever read as chosen.
    assert.match(
        read('../components/reports/PanelSummaryFigures.vue'),
        /const kind = shallowRef\(KINDS\[0\]\)/,
    );
});
