// Owner, 9 Dec 2026: Panel rows that open a record open from anywhere in the row (useRowLink); names stay links.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(
        new URL(`../../resources/js/${path}`, import.meta.url),
        'utf8',
    );

test('Panel record rows open from anywhere in the row', () => {
    const rows = {
        'components/billing/PanelAdjustmentPanel.vue':
            /@click="openRow\(\$event, child\.url\)"/,
        'components/billing/PanelClaimVersions.vue':
            /openRow\(\s*\$event,\s*index > 0 \? viewUrl\(version\.version\) : null,?\s*\)/,
        'components/panel/IssuedPacksList.vue':
            /openRow\(\$event, pack\.canOpen \? pack\.viewUrl : null\)/,
        'pages/PanelClaims/FollowUp.vue':
            /@click="openRow\(\$event, claim\.showUrl\)"/,
        'pages/PanelPaymentCorrections/Index.vue':
            /@click="openRow\(\$event, claim\.showUrl\)"/,
    };

    for (const [path, pattern] of Object.entries(rows)) {
        const page = read(path);
        assert.match(
            page,
            /import \{ openRow \} from '@\/composables\/useRowLink';/,
            path,
        );
        assert.match(page, pattern, path);
        assert.match(page, /cursor-pointer/, path);
    }

    const invoices = read('pages/PanelInvoices/Index.vue');
    assert.equal(
        invoices.match(/@click="openRow\(\$event, row\.invoiceUrl\)"/g)?.length,
        2,
        'phone card and table row',
    );
});

// Billing and Panel rebuild page 6 (owner, 24 Dec 2026): desktop rows open the record too (no side panel).
test('Panel claims: phone and desktop rows open the record; the tick box only ticks', () => {
    const page = read('pages/PanelClaims/Index.vue');
    assert.match(page, /@click="openRow\(\$event, row\.invoiceUrl\)"/);
    assert.match(page, /@click="openRow\(\$event, row\.showUrl\)"/);
    assert.match(
        page,
        /pickRow\(\s*\$event,\s*\(\) =>\s*openRow\(\$event, row\.invoiceUrl\),?\s*\)/,
    );
    assert.match(
        page,
        /pickRow\(\s*\$event,\s*\(\) =>\s*openRow\(\$event, row\.showUrl\),?\s*\)/,
    );
    assert.match(
        page,
        /'a, button, input, label, \[role="checkbox"\], \[role="menuitem"\]'/,
    );
});

test('claim documents open in a new tab from anywhere in the row', () => {
    const page = read('pages/PanelClaims/Show.vue');
    // Billing and Panel page 7 design C: deeper nesting wraps the handler; whitespace allowed.
    assert.match(
        page,
        /@click="\s*openRow\(\$event, document\.url, true\)\s*"/,
    );
});
