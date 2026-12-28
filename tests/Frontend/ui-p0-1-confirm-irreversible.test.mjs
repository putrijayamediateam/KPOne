import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// UI-P0-1 (UI consistency audit 15 Dec 2026, items S-01, S-04, S-05, S-09): irreversible writes are confirmed with the
// item named, a destructive confirm puts focus on Cancel, and Remove is never styled like the main action.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('a destructive confirm dialog focuses Cancel, a normal one still focuses Confirm', () => {
    const dialog = read(
        'resources/js/components/ui/OperationalConfirmDialog.vue',
    );
    const fn = dialog.match(
        /const onOpenAutoFocus = \(event: Event\) => \{([\s\S]*?)\n\};/,
    );
    assert.ok(fn);
    assert.match(
        fn[1],
        /if \(props\.destructive\) \{\s*\(cancelButtonRef\.value\?\.\$el as HTMLElement \| undefined\)\?\.focus\(\);\s*return;/,
    );
    assert.ok(
        fn[1].indexOf('props.destructive') <
            fn[1].indexOf('confirmButtonRef.value'),
    );
    assert.match(dialog, /ref="cancelButton"/);
});

const confirmed = [
    [
        'resources/js/components/billing/BillingWorkspace.vue',
        /@click="\s*error = '';\s*voidOpen = true;\s*"/,
        /title="Void this invoice\?"[\s\S]*?detail: `Invoice \$\{billing\.invoice\?\.number/,
    ],
    [
        'resources/js/components/billing/ReceiptRefunds.vue',
        /pending = \{\s*receipt: receipt\.publicId,/,
        /'Approve this refund\?'[\s\S]*?value: myr\(pending\?\.amountSen \?\? 0\),\s+detail: `Receipt \$\{pending\?\.receiptNumber/,
    ],
    [
        'resources/js/pages/Billing/CashClosings.vue',
        /@click="approving = closing"/,
        /title="Approve this cash closing\?"[\s\S]*?detail: `Expected [^`]*dayLabel\(day\.businessDate\)/,
    ],
    [
        'resources/js/pages/PanelClaims/Show.vue',
        /confirmingDecision\.value = true;/,
        /`Record this claim as \$\{decisionLabels\[decision\]\.toLowerCase\(\)\}\?`[\s\S]*?detail: `\$\{claim\.panelName\} · \$\{claim\.invoiceNumber\}/,
    ],
    [
        'resources/js/components/panel/PanelStatementHelper.vue',
        /@click="confirmingRemove = true"/,
        /title="Remove this statement\?"[\s\S]*?detail: `Uploaded /,
    ],
    [
        'resources/js/pages/BillingApprovalLimits/Index.vue',
        /@click="askClear\(row\)"/,
        /title="Clear this limit\?"[\s\S]*?detail:[^}]*clearing\?\.row\.name/,
    ],
];

for (const [path, opens, title] of confirmed) {
    test(`${path.split('/').pop()}: the write opens a confirm that names the item`, () => {
        const source = read(path);
        assert.match(source, /OperationalConfirmDialog/);
        assert.match(source, opens);
        assert.match(source, title);
    });
}

test('Void for reissue no longer posts on its first click', () => {
    const billing = read(
        'resources/js/components/billing/BillingWorkspace.vue',
    );
    const button = billing.match(/<Button[^>]*>Void for reissue<\/Button/);
    assert.ok(button);
    assert.doesNotMatch(button[0], /post\(/);
    assert.doesNotMatch(button[0], /variant="destructive"/);
});

test('refund and cash-closing decisions keep one idempotency key per attempt', () => {
    for (const path of [
        'resources/js/components/billing/ReceiptRefunds.vue',
        'resources/js/pages/Billing/CashClosings.vue',
    ]) {
        const source = read(path);
        assert.match(
            source,
            /decisionKeys\[[^\]]+\] \?\?= crypto\.randomUUID\(\)/,
        );
        assert.match(source, /delete decisionKeys\[/);
    }
});

test('approval limits block a second save while one is running', () => {
    const page = read('resources/js/pages/BillingApprovalLimits/Index.vue');
    assert.match(
        page,
        /const canSave = computed\(\s*\(\) =>\s*!saving\.value &&/,
    );
    assert.match(
        page,
        /if \(!clearing\.value \|\| saving\.value\) \{\s*return;\s*\}/,
    );
    assert.match(page, /saving \|\| limitsSet\(row\)\.length === 0/);
});

test('the dispensary Remove buttons are quiet and red, not outline like Save', () => {
    const page = read('resources/js/pages/Dispensary/Show.vue');

    for (const action of ['remove-service', 'remove-line']) {
        const button = page.match(
            new RegExp(`<Button[^>]*data-action="${action}"[^>]*>`),
        );
        assert.ok(button, action);
        assert.match(button[0], /variant="ghost"/);
        assert.match(button[0], /text-destructive/);
    }
});
