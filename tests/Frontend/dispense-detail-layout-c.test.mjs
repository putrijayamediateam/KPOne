import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 27 (owner, 8 Dec 2026, layout C): the CA's Dispense page with the patient in the blue card, a "Ready to
// complete?" bar, numbered medicines, add forms that open on demand and one finish card.
const show = readFileSync(
    new URL('../../resources/js/pages/Dispensary/Show.vue', import.meta.url),
    'utf8',
);

test('the CA header has its way back to the Dispensary list again', () => {
    const caHeader = show.slice(
        show.indexOf('<PageHeader\n            v-else'),
        show.indexOf('<template #title-extra>'),
    );
    assert.match(
        caHeader,
        /<template #back>\s*<BackLink\s*href="\/dispensary"\s*label="Dispensary"\s*data-testid="dispensary-back"/,
    );
    // The viewer's header keeps only its own back link.
    assert.match(show, /<template v-if="dispensary\.backLink" #back>/);
});

test('the patient sits in the blue card and the cards are soft', () => {
    assert.match(
        show,
        /dark:bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.30\)[^"]*"\s*aria-label="Patient"/,
    );
    assert.doesNotMatch(show, /rounded-xl border bg-card shadow-card/);
    assert.doesNotMatch(show, /border-2 border-foreground/);
});

test('"Ready to complete?" shows one segment per line and is the one place for the counts', () => {
    assert.match(show, /'Ready to complete\?'/);
    assert.match(show, /data-testid="dispensary-progress"/);
    assert.match(show, /saved \? 'bg-success' : 'bg-warning\/40'/);
    assert.doesNotMatch(show, /Not saved yet<\/dt>/);
    assert.doesNotMatch(show, /Checked by scan\s*<\/dt>/);
});

test('the medicines are numbered and each add form opens only on demand', () => {
    assert.match(show, /v-for="\(item, index\) in visibleItems"/);
    assert.match(show, /\{\{ index \+ 1 \}\} ·/);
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
test('each medicine shows ordered → given, amber when it differs from the order', () => {
    assert.match(show, /sm:grid-cols-\[minmax\(0,1fr\)_auto_minmax\(0,1fr\)\]/);
    assert.match(show, /<ArrowRight[\s\S]*?aria-hidden="true"/);
    assert.match(
        show,
        /differsFromOrder\(item\)\s*\?\s*'bg-warning-wash text-warning-strong/,
    );
    assert.match(show, /· differs from the order/);
    // A line the CA added was never ordered, so it always differs.
    assert.match(show, /item\.source !== 'doctor' \|\|/);
    // Save is the filled button at the end of the row; the unsaved mark sits at the top of the card.
    assert.match(
        show,
        /class="order-last sm:ml-auto"[\s\S]*?data-action="save-line"/,
    );
    assert.match(show, /max-w-\[45%\][\s\S]*?data-testid="line-unsaved"/);
});
