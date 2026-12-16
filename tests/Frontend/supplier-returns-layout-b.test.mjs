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

test('two columns, the steps as a strip on the chosen return, no third column', () => {
    assert.match(page, /lg:grid-cols-\[300px_minmax\(0,1fr\)\]/);
    const chosen = page.slice(page.indexOf('aria-label="Selected return"'));
    assert.match(chosen, /data-testid="return-steps"/);
    assert.match(chosen, /The approver is never the person who asked\./);
    assert.doesNotMatch(page, /rounded-\[14px\] border bg-card/);
    assert.doesNotMatch(page, /No steps yet\./);
});

test('the main action is the bold button; when nothing is open the list starts on All', () => {
    assert.match(
        page,
        /class="min-h-11 rounded-full px-\[22px\] font-semibold lg:min-h-9"\s+@click="showAction\(currentReturn, 'approved'\)"/,
    );
    assert.match(
        page,
        /props\.returns\.returns\.rows\.some\(isOpenReturn\) \? 'open' : 'all'/,
    );
});
