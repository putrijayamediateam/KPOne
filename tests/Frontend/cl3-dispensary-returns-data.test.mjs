// CL3 (owner rule 29 Nov 2026): Returns to check matches the demo where KPOne already records the data. Read only.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Dispensary/ReturnsToCheck.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

test('CL3: a summary strip for the whole branch', () => {
    assert.match(page, /data-testid="returns-summary"/);

    for (const label of [
        'waiting at ${props.returns.branchName}',
        "label: 'oldest wait'",
        "label: 'controlled waiting'",
        'disposed · ${s.checkedByOutcome.quarantine} quarantined',
    ]) {
        assert.ok(page.includes(label), label);
    }
});

test('CL3: from 1024 px the waiting list sits beside the chosen return, still read only', () => {
    assert.ok(
        flat.includes(
            'class="hidden items-start gap-4 lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,26rem)]"',
        ),
    );
    assert.match(page, /v-if="!checked && selected"/);
    assert.match(
        page,
        /:aria-pressed="\s*selected\.publicId === row\.publicId\s*"/,
    );
    assert.match(page, /aria-controls="return-detail"/);
    // The table stays below 1024 px on the waiting tab and at every width from 768 px on the checked tab.
    assert.ok(flat.includes(`<div :class="checked ? '' : 'lg:hidden'">`));
    // The outcomes reuse the check panel's own words; nothing is saved here.
    assert.match(page, /RETURN_CHECK_OUTCOMES\[key\]\.help/);
    assert.match(page, /'Not for controlled medicines\.'/);
    assert.match(page, />\s*Open case to check\s*</);
    assert.doesNotMatch(
        page,
        /useForm|router\.post|router\.put|fetch\(|requestJson/,
    );
});

test('CL3: the detail facts and the row line', () => {
    for (const key of [
        "'Patient'",
        "'Quantity returned'",
        "'Reason'",
        "'Condition seen'",
        "'Recorded by'",
        "'Recorded at'",
        "'Visit'",
    ]) {
        assert.ok(page.includes(`key: ${key}`), key);
    }

    assert.ok(
        page.includes(
            '`${row.quantity} ${row.unit} returned (${row.dispensed} dispensed)`',
        ),
    );
    assert.ok(page.includes('`waiting ${duration(row.waitingMinutes)}`'));
});
