import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { parse, compileTemplate } from '@vue/compiler-sfc';
import ts from 'typescript';
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Insights/Report.vue');

test('daily aggregate actions compile with permission URLs, bounded mobile layout and separate bases', () => {
    const { descriptor } = parse(page);
    assert.deepEqual(
        compileTemplate({
            source: descriptor.template.content,
            filename: 'Report.vue',
            id: 'report',
        }).errors,
        [],
    );
    assert.match(page, /\.\.\.\(props\.dailyDownloadUrl/);
    assert.match(page, /Net invoice sales by day \(CSV\)/);
    assert.match(page, /Receipts by day and payment method \(CSV\)/);
    assert.match(page, /url: props\.dailyDownloadUrl/);
    assert.match(page, /the day the money was received, not the invoice day/);
    assert.match(page, /report\.value\.dailyReceipts\.filter/);
    // Reports idea 4 (owner, 28 Dec 2026): one row a day; each method's figures open under it.
    assert.match(page, /<ReceiptDays/);
    const days = read('resources/js/components/insights/ReceiptDays.vue');
    assert.match(days, /No receipts/);

    for (const field of ['receiptsSen', 'reversedSen', 'netSen']) {
        assert.match(days, new RegExp(`myr\\(row\\.${field}\\)`));
    }

    assert.doesNotMatch(page, /v-html|localStorage|sessionStorage/);
    const controller = read(
        'app/Http/Controllers/ClinicInsightsController.php',
    );
    assert.match(controller, /DailyReportExportService::PAYMENTS_PERMISSION/);
    assert.match(controller, /'dailyDownloadUrl'.*\$actor->can/);
    assert.match(controller, /'from' => \$from, 'to' => \$to/);
});

test('both downloads always use the filters on screen', () => {
    assert.doesNotMatch(page, /exportDirty|Apply filters/);
    assert.equal(page.match(/@update:model-value="applyFilters"/g)?.length, 2);
    assert.match(page, /@change="applyDateRange"/);
});

test('receipt display hides only all-zero rows and the sales trend exposes daily distinct counts', () => {
    const script = parse(page).descriptor.scriptSetup.content;
    const ast = ts.createSourceFile(
        'Report.ts',
        script,
        ts.ScriptTarget.Latest,
        true,
        ts.ScriptKind.TS,
    );
    const bodies = {};
    let nounBody;
    const visit = (node) => {
        if (
            ts.isVariableDeclaration(node) &&
            node.name.getText(ast) === 'patientNoun'
        ) {
            nounBody = node.initializer.body.getText(ast);
        }

        if (
            ts.isVariableDeclaration(node) &&
            ['visibleReceiptRows', 'chartPoints'].includes(
                node.name.getText(ast),
            )
        ) {
            bodies[node.name.getText(ast)] =
                node.initializer.arguments[0].body.getText(ast);
        }

        ts.forEachChild(node, visit);
    };
    visit(ast);
    const rows = [
        { receiptsSen: 0, reversedSen: 0, netSen: 0 },
        { receiptsSen: 100, reversedSen: 0, netSen: 100 },
        { receiptsSen: 100, reversedSen: 100, netSen: 0 },
        { receiptsSen: 0, reversedSen: 0, netSen: 1 },
    ];
    const original = structuredClone(rows);
    const visible = new Function(
        'report',
        `return (${bodies.visibleReceiptRows});`,
    )({ value: { kind: 'payments', dailyReceipts: rows } });
    assert.deepEqual(visible, rows.slice(1));
    assert.deepEqual(rows, original);
    const noun = new Function('count', `return (${nounBody});`);
    assert.equal(noun(0), 'patients');
    assert.equal(noun(1), 'patient');
    assert.equal(noun(2), 'patients');
    const points = new Function(
        'report',
        'money',
        'patientNoun',
        bodies.chartPoints.slice(1, -1),
    )(
        {
            value: {
                kind: 'sales',
                dailyTrend: [
                    { date: '2026-12-31', salesSen: 1234, patients: 2 },
                ],
            },
        },
        (value) => String(value),
        noun,
    );
    assert.equal(points[0].patients, 2);
    assert.match(points[0].detail, /2 distinct patients/);
    const singular = new Function(
        'report',
        'money',
        'patientNoun',
        bodies.chartPoints.slice(1, -1),
    )(
        {
            value: {
                kind: 'sales',
                dailyTrend: [
                    { date: '2026-12-31', salesSen: 1234, patients: 1 },
                ],
            },
        },
        (value) => String(value),
        noun,
    );
    assert.match(singular[0].detail, /1 distinct patient$/);
    // Daniel: under each bar only the number; the word "patients" appears once, in the caption.
    assert.match(
        page.replace(/\s+/g, ' '),
        />\{\{ point\.patients \}\}<\/span/,
    );
    assert.doesNotMatch(
        page.replace(/\s+/g, ' '),
        /point\.patients \}\} \{\{ patientNoun/,
    );
    assert.match(
        page,
        /one patient counts once a day, so the days need not add up to the period/,
    );
});
