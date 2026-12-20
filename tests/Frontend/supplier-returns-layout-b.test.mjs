// Page review 66 (owner pick 9 Dec 2026, layout B): blue card with search, scan and figures; list | chosen return.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/SupplierReturns.vue',
        import.meta.url,
    ),
    'utf8',
);

test('a blue card holds search, the barcode scan, four figures and the folded page text', () => {
    const hero = page.slice(
        page.indexOf('data-testid="returns-hero"'),
        page.indexOf('aria-labelledby="returns-heading"'),
    );
    assert.match(hero, /role="search"/);
    assert.match(hero, /<ScanInput\s+context="search"/);
    assert.match(hero, /v-show="scanOpen"/);
    assert.match(hero, /data-testid="returns-strip"/);
    assert.match(hero, /v-show="aboutOpen"/);
    assert.match(
        hero,
        /KPJaya\s+moves no money and restocks nothing automatically/,
    );

    for (const label of [
        'Waiting for approval',
        'Ready to dispatch',
        'Credit note to record',
        'Returns in total',
    ]) {
        assert.ok(page.includes(`label: '${label}'`), label);
    }
});

// UI parity (owner, 18 Dec 2026): the prototype's Returns table; the chosen return opens in a pop-up.
test('a table of returns, the steps as a strip on the chosen return in a pop-up', () => {
    assert.match(page, /aria-label="Supplier returns"/);
    assert.match(page, /data-testid="return-popup"/);
    const chosen = page.slice(page.indexOf('aria-label="Selected return"'));
    assert.match(chosen, /data-testid="return-steps"/);
    assert.match(chosen, /The approver is never the person who asked\./);
    assert.doesNotMatch(page, /rounded-\[14px\] border bg-card/);
    assert.doesNotMatch(page, /No steps yet\./);
});

test('the main action is the bold button; Open shows any return', () => {
    assert.match(
        page,
        /class="min-h-11 rounded-full px-\[22px\] font-semibold lg:min-h-9"\s+@click="showAction\(currentReturn, 'approved'\)"/,
    );
    assert.match(page, /@click="openReturn\(row\.id\)"/);
});
