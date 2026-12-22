import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 27 (owner, 8 Dec 2026, layout C): the CA's Dispense page with the patient in the blue card, a "Ready to
// complete?" bar, numbered medicines, add forms that open on demand and one finish card.
const show = readFileSync(
    new URL('../../resources/js/pages/Dispensary/Show.vue', import.meta.url),
    'utf8',
);

// Clinic operation rebuild (owner, 22 Dec 2026, page 10): the CA's pop-up head is the prototype's: the title names the
// queue number and the patient, and the round close button goes back to the board.
test('the CA header is the prototype pop-up head with a close button back to the board', () => {
    const caHeader = show.slice(
        show.indexOf('data-testid="dispensary-header"'),
        show.indexOf('</header>'),
    );
    assert.match(
        caHeader,
        /href="\/registration\?tab=dispensary"\s*aria-label="Close"[\s\S]*?data-testid="dispensary-close"/,
    );
    assert.match(caHeader, /\{\{ dialogTitle \}\}/);
    // The viewer's header keeps only its own back link.
    assert.match(show, /<template v-if="dispensary\.backLink" #back>/);
});

// Clinic operation (owner, 20 Dec 2026, from the prototype): the patient side is one grey panel: the name, a sub
// line, the allergy line, then each fact as a small label over its value.
test('the patient sits in one grey panel and the cards are soft', () => {
    assert.match(
        show,
        /rounded-2xl bg-muted\/70 p-4[^"]*"\s*data-testid="dispensary-left"/,
    );
    assert.match(
        show,
        /aria-label="Patient"\s*data-testid="dispensary-patient"/,
    );

    for (const label of [
        'Queue number',
        'Coverage',
        'Identity',
        'Phone',
        'Diagnosis',
        'Visit reason',
        "Doctor's note",
    ]) {
        assert.ok(
            show.includes(`label: '${label}'`) ||
                show.includes(`label: "${label}"`),
            label,
        );
    }

    assert.doesNotMatch(show, /rounded-xl border bg-card shadow-card/);
    assert.doesNotMatch(show, /border-2 border-foreground/);
});

// Clinic operation rebuild (owner, 22 Dec 2026, page 10): the counts are one "Save every line" chip, no bar.
test('"Ready to complete?" is the one place for the counts', () => {
    assert.match(show, /'Ready to complete\?'/);
    assert.match(show, /label: `Save every line \(\$\{savedCount\.value\} of/);
    assert.doesNotMatch(show, /Not saved yet<\/dt>/);
    assert.doesNotMatch(show, /Checked by scan\s*<\/dt>/);
});

// Clinic operation rebuild (owner, 22 Dec 2026, page 10): no line numbers, as in the prototype.
test('each add form opens only on demand', () => {
    assert.match(show, /v-for="item in visibleItems"/);
    assert.match(
        show,
        /dispensary\.can\.update &&\s*\(addingMedicine \|\| !visibleItems\.length\)/,
    );
    assert.match(show, /v-if="dispensary\.can\.update && addingService"/);
    assert.match(show, /addingMedicine\.value = true;/);
});

// Clinic operation (owner's design B, 20 Dec 2026): Return to Doctor moves up beside the [Scan | Medicine | Service]
// group; the finish card keeps the call, the [Save all lines | View labels | Print labels] group and the main action.
// Clinic operation (owner, 20 Dec 2026, from the prototype): the call bar with Start Dispensing sits at the top of the
// lists; the finish card keeps the lines and labels group and the main action.
test('the call bar opens the lists; the finish card holds the lines and labels group and the main action; Return to Doctor sits by the add group', () => {
    assert.match(
        show,
        /data-testid="dispensary-main"[\s\S]*?data-testid="dispensary-actions"[\s\S]*?data-testid="dispensary-start"[\s\S]*?data-testid="dispensary-add-group"/,
    );
    const finish = show.slice(show.indexOf('data-testid="dispensary-finish"'));
    assert.match(
        finish.slice(0, finish.indexOf('data-testid="dispensary-verify"')),
        /data-testid="dispensary-line-tools"[\s\S]*?data-testid="dispensary-primary"/,
    );
    assert.match(
        show,
        /data-testid="dispensary-add-group"[\s\S]*?Return to\s+Doctor/,
    );
});

// Page review 27, inside B (owner, 8 Dec 2026): the doctor's order, an arrow, then what is given, amber when it differs.
// Clinic operation (owner, 20 Dec 2026, from the prototype): one compact row (medicine and directions, what is
// given and the batch, the label), then "Doctor ordered: … · You give: …", amber when it differs.
test('each medicine is one compact row, then the order beside what is given, amber when it differs', () => {
    assert.match(
        show,
        /sm:grid-cols-\[minmax\(0,1fr\)_minmax\(0,200px\)_auto\]/,
    );
    assert.match(show, /data-testid="line-label-status"/);
    assert.match(show, /'Label printed'[\s\S]*?'No label yet'/);
    assert.match(
        show,
        /Doctor ordered:\s*\{\{ displayQuantity\(item\.quantityOrdered\) \}\}/,
    );
    assert.match(show, /differsFromOrder\(item\)\s*\?\s*'text-warning-strong'/);
    assert.match(show, /· differs from the order/);
    // A line the CA added was never ordered, so it always differs.
    assert.match(show, /item\.source !== 'doctor' \|\|/);
    // Save is the filled button at the end of the row; the unsaved mark sits at the top right of the row.
    assert.match(
        show,
        /class="order-last sm:ml-auto"[\s\S]*?data-action="save-line"/,
    );
    assert.match(show, /max-w-\[45%\][\s\S]*?data-testid="line-unsaved"/);
});
