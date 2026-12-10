// Page review 110, layout C (owner, 8 Dec 2026): the screen around the claim pack gets the shared back button, a blue
// top card with the Panel, the pack's figures and Print, and a numbered page list that follows the sheet being read.
// The A4 sheets themselves are unchanged.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const pack = readFileSync(
    new URL('../../resources/js/pages/PanelClaims/Pack.vue', import.meta.url),
    'utf8',
);

test('the title line uses the shared back button and the letterhead warning is a tint', () => {
    assert.match(pack, /<BackLink :href="backUrl" :label="backLabel" \/>/);
    assert.doesNotMatch(pack, /← \{\{ backLabel \}\}|>PAGES<|rounded-\[20px\]/);
    assert.match(pack, /rounded-xl bg-destructive\/10/);
});

test('the blue top card holds the Panel, three figures and Print, and never prints', () => {
    const hero = pack.slice(
        pack.indexOf('data-testid="pack-toolbar"') - 400,
        pack.indexOf('data-testid="pack-pages"'),
    );

    assert.match(hero, /rgba\(0,122,255,0\.16\)/);
    assert.match(hero, /dark:bg-\[linear-gradient/);
    assert.match(hero, /print:hidden/);
    assert.match(hero, /pack\.panelName/);
    assert.equal(hero.match(/bg-card\/70/g)?.length, 3);
    assert.match(hero, /pack\.claimCount/);
    assert.match(hero, /sheetCount/);
    assert.match(hero, /myr\(pack\.totalClaimSen\)/);
    assert.match(hero, /data-testid="pack-print"/);
});

test('the page list is numbered and its highlight follows the sheet in view', () => {
    assert.match(pack, /<SlidingPill pill-class="bg-accent" \/>/);
    assert.match(
        pack,
        /:aria-current="\s*activeSheet === sheet\.id \? 'true' : undefined\s*"/,
    );
    assert.match(pack, /new IntersectionObserver\(/);
    assert.match(pack, /onBeforeUnmount\(\(\) => observer\?\.disconnect\(\)\)/);
    assert.match(
        pack,
        /rounded-full bg-primary px-1\.5 py-px text-\[11px\] font-semibold/,
    );
});
