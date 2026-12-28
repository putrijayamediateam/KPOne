import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { parse, compileTemplate } from '@vue/compiler-sfc';
import ts from 'typescript';
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Reports/BranchReport.vue');
// CL3 (layout assertion, owner standing approval 28 Nov): Prettier wraps lines by indentation, so the two
// assertions that match across a line break read the page with its whitespace normalised.
const flatPage = page
    .replace(/\(\s+/g, '(')
    .replace(/,?\s+\)/g, ')')
    .replace(/\s+/g, ' ');
test('branch report shell reuses staged chips, guarded runs, safe scrolling and branch-local generation', () => {
    const descriptor = parse(page).descriptor;
    assert.deepEqual(
        compileTemplate({
            source: descriptor.template.content,
            filename: 'Report.vue',
            id: 'report',
        }).errors,
        [],
    );
    assert.match(page, /MultiSelectFilterChip/);
    assert.match(page, /v-if="canExport"/);
    assert.match(page, /busy \|\| !data \|\| dirty/);

    // Changed 2026-12-28 (Reports ideas 10 and 11): every report has its own part, each on the standard table.
    for (const part of [
        'DailySummaryFigures',
        'ReceiptDetailTable',
        'PanelSummaryFigures',
        'StockMovementTable',
    ]) {
        assert.ok(page.includes(`'/reports/`) && page.includes(part), part);
        assert.match(
            read(`resources/js/components/reports/${part}.vue`),
            /<OperationalTable/,
        );
    }

    assert.match(
        read('resources/js/components/ui/table/OperationalTable.vue'),
        /max-w-full overflow-x-auto/,
    );
    assert.match(
        flatPage,
        /formatDateTime\(data\.value\.generatedAt, props\.branch\.timezone\)/,
    );
    assert.match(page, /ownGeneration !== generation/);
    assert.match(page, /request\?\.abort/);
    assert.match(page, /branchContext\?\.active\?\.id/);
    assert.doesNotMatch(page, /v-html|localStorage|sessionStorage/);
});
test('dirty-state expression disables stale dates, applied multi-values and pending chips', () => {
    const script = parse(page).descriptor.scriptSetup.content;
    const ast = ts.createSourceFile(
        'Report.ts',
        script,
        ts.ScriptTarget.Latest,
        true,
        ts.ScriptKind.TS,
    );
    let expression;
    const visit = (node) => {
        if (
            ts.isVariableDeclaration(node) &&
            node.name.getText(ast) === 'dirty'
        ) {
            expression = node.initializer.arguments[0].body.getText(ast);
        }

        ts.forEachChild(node, visit);
    };
    visit(ast);
    const initial = {
        from: '2026-12-31',
        to: '2027-01-01',
        page: 1,
        methods: [],
        visit_types: [],
    };
    const draft = { value: structuredClone(initial) },
        applied = { value: structuredClone(initial) },
        pending = { value: {} };
    const dirty = () =>
        new Function('draft', 'applied', 'pending', `return (${expression});`)(
            draft,
            applied,
            pending,
        );
    assert.equal(dirty(), false);
    draft.value.from = '2026-12-30';
    assert.equal(dirty(), true);
    draft.value = structuredClone(initial);
    draft.value.methods = ['1'];
    assert.equal(dirty(), true);
    draft.value = structuredClone(initial);
    pending.value = { methods: true };
    assert.equal(dirty(), true);
    pending.value = {};
    draft.value.page = 2;
    assert.equal(dirty(), false);
});
test('daily summary labels distinct cohorts and uses existing financial projections', () => {
    const service = read(
        'app/Domain/Shared/Services/DailySummaryReportService.php',
    );
    assert.match(service, /branchReceiptRows/);
    assert.match(service, /FinancialLedger::class/);
    assert.match(service, /Total is net receipts only/);
    assert.match(
        service,
        /Total received \(Cash \+ Non-cash\) \(receipt date, MYR\)/,
    );
    assert.match(service, /Panel and Due are not included in Total received/);
    assert.match(
        service,
        /Payment-method filters apply to receipt columns only/,
    );
    const boundary = read('app/Domain/Shared/Services/BranchReportService.php');
    assert.match(boundary, /REPEATABLE READ/);
    assert.match(boundary, /ReportCsv::MAX_ROWS/);
    assert.match(boundary, /getAllPermissions/);
    assert.match(boundary, /AuditRecorder::class/);
    const routes = read('routes/web.php');
    assert.match(
        routes,
        /reports\/daily-summary\/download[^\n]*throttle:reports-downloads/,
    );
});

test('Panel summary reuses eligibility and existing accepted-outstanding measures without patient projection', () => {
    const panel = read(
        'app/Domain/Shared/Services/PanelSummaryReportService.php',
    );
    assert.match(panel, /approvedAllocations/);
    assert.match(
        read('resources/js/components/reports/PanelSummaryFigures.vue'),
        /result\.count === 1 \? 'Panel' : 'Panels'/,
    );
    assert.match(panel, /PanelClaimAmounts::summary/);
    assert.match(panel, /first submitted date/);
    assert.match(panel, /Unclaimed over 90 days/);
    assert.doesNotMatch(
        panel,
        /patient_name|full_name|member_reference|diagnosis|treatment|remarks/,
    );
    assert.match(
        read(
            'app/Domain/Visit/Billing/Services/PanelClaimDirectoryService.php',
        ),
        /PanelClaimAmounts::summary/,
    );
    assert.match(page, /v-if="options\?\.methods"/);
    assert.match(page, /v-if="options\?\.visit_types"/);
});

test('stock summary has exact quantity-only movement reconciliation with no valuation or personal fields', () => {
    const stock = read(
        'app/Domain/Shared/Services/StockMovementReportService.php',
    );
    assert.match(stock, /InventoryMovementProjection::query/);
    assert.match(stock, /intdiv/);
    assert.match(stock, /Reconciles/);
    assert.match(
        stock,
        /Opening \+ received - dispensed \+ adjusted \+ transferred = closing/,
    );
    assert.doesNotMatch(
        stock,
        /unit_cost_sen|supplier_id|patient_name|full_name|member_reference|reference_public_id|batch_number/,
    );
    assert.doesNotMatch(stock, /\(float\)|number_format/);
});

test('stock opening entries are explained under How this is counted', () => {
    assert.match(
        flatPage,
        /props\.endpoint === '\/reports\/stock-movement' \? \[[\s\S]*Adjusted includes opening-balance entries recorded during the selected period\.[\s\S]*<CountNotes :lines="notes" \/>/,
    );
});

test('Receipt Detail Report reuses receipt evidence and guards personal preparation behind scope and cap', () => {
    const transaction = read(
        'app/Domain/Shared/Services/TransactionReportService.php',
    );
    // BIL-8 (owner approval 2026-11-06): Receipt Detail Report extends the shared boundary, so the transaction
    // isolation, the audit call and the cap check live in BranchReportService.
    const shared = read('app/Domain/Shared/Services/BranchReportService.php');
    assert.match(transaction, /PostedReceiptProjection::query/);
    assert.match(transaction, /PostedReceiptProjection::amounts/);
    assert.match(transaction, /PostedReceiptProjection::filterVisitTypes/);
    assert.match(shared, /REPEATABLE READ/);
    assert.match(transaction, /self::PAGE_SIZE/);
    assert.ok(
        transaction.indexOf('$this->guardWindow(') > -1 &&
            transaction.indexOf('$this->guardWindow(') <
                transaction.indexOf('$this->identities($receipts)'),
    );
    assert.match(
        shared,
        /function guardWindow[\s\S]*\$count > ReportCsv::MAX_ROWS/,
    );
    assert.match(transaction, /Not shown \(no invoice allocation\)/);
    assert.match(transaction, /Payment method code/);
    assert.match(transaction, /if \(\$download\)/);
    assert.match(shared, /AuditRecorder::class/);
    assert.doesNotMatch(
        transaction,
        /identity_number|passport|nric|phone_number|email_address|diagnosis_text|bill_to_revisions|invoice_notes/,
    );
    assert.match(
        read('routes/web.php'),
        /reports\/transactions\/download[^\n]*throttle:reports-downloads/,
    );
    assert.match(
        read('app/Domain/Access/ReportPermissions.php'),
        /reports\.transactions\.view\.branch/,
    );
});
