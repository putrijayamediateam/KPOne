import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Inventory/SupplierInvoices.vue');
const flat = page.replace(/\s+/g, ' ');
const suppliers = read(
    'resources/js/pages/InventoryServicesSettings/Suppliers.vue',
);
const supplierFlat = suppliers.replace(/\s+/g, ' ');

// STK-49 (design note STK-49-DESIGN.md revision 2 with Daniel's conditions).
test('STK-49: the Due line reads in words with a dot, and never shows money', () => {
    for (const words of [
        'Paid on ${invoice.payment?.paidOn',
        "'Terms not set'",
        "`Overdue by ${plural(invoice.due.days ?? 0, 'day')}`",
        "`Due in ${plural(invoice.due.days ?? 0, 'day')}`",
    ]) {
        assert.ok(page.includes(words), words);
    }

    assert.match(
        page,
        /tone: \(invoice\.due\.days \?\? 0\) <= 3 \? 'warning' : 'neutral'/,
    );
    assert.match(page, /tone: 'danger'/);
    const due = page.slice(
        page.indexOf('const dueWords'),
        page.indexOf('const undoReasons'),
    );
    assert.doesNotMatch(due, /money|Sen\b|RM/);
});

test('STK-49: the payment filter is a segmented control with counts from 1024 px and a select on a phone', () => {
    assert.match(page, /data-testid="pay-filter"/);
    assert.match(
        page,
        /class="hidden w-full gap-0\.5 rounded-full bg-muted p-0\.5 lg:flex"/,
    );
    assert.match(page, /invoices\.payCounts\[filter\.value\]/);
    assert.match(
        page,
        /class="grid gap-1 text-\[13px\] font-medium lg:hidden"/,
    );
    assert.match(flat, /Overdue = unpaid and past the due date\./);
});

test('STK-49: Paid in Bukku is an outline button for Finance only, with the top sentence and one Record as paid', () => {
    assert.match(
        page,
        /v-if="invoices\.canPay"\s+type="button"\s+variant="outline"[\s\S]{0,400}>Paid in Bukku<\/Button/,
    );
    assert.match(
        flat,
        /This only records that you paid it in Bukku\. KPJaya does not pay or send anything\./,
    );
    assert.match(page, /confirm-label="Record as paid"/);
    assert.match(page, /:max="invoices\.today"/);
    assert.match(page, /\{\{ paying\.reference\.length \}\} \/ 60/);
    assert.match(page, /idempotency_key: paying\.key/);
});

test('STK-49: Undo paid is a quiet link with reasons as radios and the history kept visible', () => {
    assert.match(page, /data-testid="undo-paid"/);

    for (const label of ['Ticked by mistake', 'Payment bounced', 'Other']) {
        assert.ok(page.includes(`label: '${label}'`), label);
    }

    assert.match(page, /name="undo-reason"/);
    assert.match(flat, /Pick a reason to continue\./);
    assert.match(page, /lock_version: payment\.lockVersion/);
    assert.match(page, /aria-label="Payment history"/);
});

test('STK-49: the supplier form has Payment terms (days) with "days" beside it and the agreed help', () => {
    assert.match(supplierFlat, /Payment terms \(days\)/);
    assert.match(suppliers, />days<\/span/);
    assert.match(
        supplierFlat,
        /0 means cash on delivery\. Leave blank if not set\. Bills already recorded keep their old terms\./,
    );
    assert.match(suppliers, /v-if="canEditTerms"/);
    assert.match(
        suppliers,
        /\.patch\(\s*`\/inventory-services-settings\/suppliers\/\$\{encodeURIComponent\(supplier\.publicId\)\}`/,
    );
    assert.match(suppliers, /fields: \{ payment_terms_days:/);
});
