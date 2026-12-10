import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/Approvals/Index.vue', import.meta.url),
    'utf8',
);

test('page 118 Approvals: one grouped list with solid blue count badges', () => {
    assert.match(page, /data-test="approvals-list"/);
    assert.match(
        page,
        /'rounded-full bg-primary px-1\.5 py-px text-\[11px\] font-semibold tabular-nums text-primary-foreground'/,
    );
    assert.doesNotMatch(page, /bg-info-wash/);
    assert.doesNotMatch(page, /approvals-strip/);
});

test('page 118 Approvals: the chosen item sits in the blue card with one Open link', () => {
    assert.match(
        page,
        /id="approval-chosen"[\s\S]*?bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.16\)/,
    );
    assert.match(page, />Open to decide<\/Link/);
    assert.match(page, /:href="openHref\(current\)"/);
});

test('page 118 Approvals: soft cards only, description is the branch', () => {
    assert.doesNotMatch(page, /rounded-\[14px\] border/);
    assert.match(page, /:description="branch\?\.name \?\? ''"/);
});
