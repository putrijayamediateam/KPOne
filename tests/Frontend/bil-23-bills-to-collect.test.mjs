import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// BIL-23: "Bills to collect" shows pay later and money due now on completed visits, with what each bill still owes.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8').replace(
        /\s+/g,
        ' ',
    );
const page = read('resources/js/pages/Billing/PayLaterCollections.vue');

// Billing and Panel build, page 3 (owner, 22 Dec 2026: no help cards): the explanation text is gone.
test('the page is named Bills to collect and says what it lists', () => {
    assert.ok(page.includes('<Head title="Bills to collect" />'));
    assert.ok(page.includes('`Bills to collect · ${collections.branch}`'));
    assert.ok(!page.includes('HelpfulInfo'));
});

// Billing and Panel build, page 3: the table row shows Approved pay later, Paid so far, then what is still due.
test('the wide-screen row has Pay later, Due now and Still owed', () => {
    const row = page.split('data-testid="pay-later-row"')[1].split('</tr>')[0];
    const order = [
        'myr(row.approvedSen)',
        'detailOf(row)?.paidSen',
        '{{ myr(owedOf(row)) }}',
        '}} due now',
    ];
    let last = -1;

    for (const marker of order) {
        const at = row.indexOf(marker);
        assert.ok(at > last, `${marker} is in order`);
        last = at;
    }
});

test('each card leads with what the bill still owes and breaks it down', () => {
    const card = page
        .split('data-testid="pay-later-card"')[1]
        .split('</article>')[0];
    const order = [
        'Still owed',
        'myr(owedOf(row))',
        'bill-card-breakdown',
        'Pay later',
        'Due now',
        'row.patientName',
    ];
    let last = -1;

    for (const marker of order) {
        const at = card.indexOf(marker);
        assert.ok(at > last, `${marker} is in order`);
        last = at;
    }
});

test('money due now with no pay-later counts days since the visit', () => {
    assert.ok(
        page.includes("`${days} ${days === 1 ? 'day' : 'days'} since visit`"),
    );
    // Billing and Panel build, page 3: only the phone card counts days; the table shows the due date chip.
    assert.equal(page.split('daysSinceVisit(row.daysOverdue)').length - 1, 1);
    assert.equal(
        page.split('row.daysOverdue > 0 && dueNowOf(row) > 0').length - 1,
        1,
    );
});

test('a bill with money due now still shows its agreed pay-later date', () => {
    assert.ok(page.includes('payLaterDue?: Record<string, string>;'));
    assert.ok(page.includes('data-testid="bill-card-pay-later-due"'));
    assert.ok(page.includes('aria-label="Bills to collect"'));
});

// Page 39 (layout C, owner 2026-12-08): the past-due tile is shorter and Approved pay later is a line in the row.
test('a bill with money due now reads Now in its due date, and the totals card says what it counts', () => {
    // Billing and Panel build, page 3: card, table chip, table date, and the Take payment pop-up.
    assert.equal(
        page.split("dueNowOf(row) > 0 ? 'Now' : row.dueDate").length - 1,
        4,
    );
    assert.ok(page.includes("{ key: 'past', label: 'Past due' }"));
    assert.match(page, />\s*Approved pay later\s*<\/dt>/);
    assert.ok(page.includes('v-if="row.approvedSen > 0"'));
});
