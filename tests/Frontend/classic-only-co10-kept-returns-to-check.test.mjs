// Classic only, CO-10: the Classic half of ui-restyle-d1-returns-to-check, kept when the V2 look was removed.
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

test('Returns to check uses theme tokens only and no version switch', () => {
    assert.equal(
        /\b(bg|text|border)-(slate|gray|zinc|amber|pink|red|emerald|blue)-\d/.test(
            page,
        ),
        false,
    );
    // Page review 31 (owner, 8 Dec 2026, C): dark: appears only on the blue selected-return card.
    const outsideCard = page.replace(
        /<section\s+v-if="selected"[\s\S]*?data-testid="selected-return"/,
        '',
    );
    assert.equal(outsideCard.includes('dark:'), false);
    assert.doesNotMatch(page, /useUiVersion|isV2|v2:/);
});

// Page review 31 (owner, 8 Dec 2026, C): the table and the phone cards became one list of soft rows with the chosen
// return in a card beside it (above it below 1024 px); these two tests replace the table and card tests.
test('one list of soft rows at every width, with the chosen return beside it', () => {
    assert.ok(
        flat.includes(
            '<ul class="flex flex-col gap-2" aria-label="Returns to check">',
        ),
    );
    // Owner, 9 Dec 2026 (option 2): the chosen row is row-chosen; the others keep the white card.
    assert.ok(
        flat.includes('rounded-2xl px-4 py-3 text-left text-sm shadow-card'),
    );
    assert.match(flat, /\? 'row-chosen' : 'bg-card'/);
    assert.ok(flat.includes('lg:grid-cols-[minmax(0,1fr)_360px]'));
    assert.ok(flat.includes('order-first'));
});

test('each row keeps the quantity, patient and time on one line', () => {
    assert.ok(
        flat.includes(
            '{{ row.quantity }} {{ row.unit }} · {{ row.patient }} · {{ checked ? row.checkedAt : row.recordedAt }}',
        ),
    );
    assert.ok(flat.includes('{{ by(selected) }} · {{ selected.recordedAt }}'));
    assert.equal(page.includes('<table'), false);
});
