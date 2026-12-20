import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Dispensary/Show.vue');
const invoices = read('resources/js/pages/Visits/History.vue');

// Clinic operation (owner, 19 Dec 2026): Dispensing opens as a pop-up over the board, so it is two columns from lg:
// the patient on the left, the lists with the summary and finish card under them on the right.
test('Dispensary retains three regions in two columns from lg while Invoices keeps lg', () => {
    // Page review 25 (owner, 8 Dec 2026, layout C): visit history is two columns now; its bill is a tab.
    assert.ok(
        invoices.includes('lg:grid-cols-[minmax(0,300px)_minmax(0,1fr)]'),
    );
    assert.ok(page.includes('lg:grid-cols-[minmax(0,280px)_minmax(0,1fr)]'));
    assert.match(
        page,
        /lg:col-start-2[^"]*"[^>]*data-testid="dispensary-right"|data-testid="dispensary-right"[^>]*lg:col-start-2/,
    );

    for (const id of [
        'dispensary-left',
        'dispensary-main',
        'dispensary-right',
    ]) {
        assert.ok(page.includes(`data-testid="${id}"`), id);
    }
});

test('the left column holds the patient and allergies, the centre the editable lists, the right the actions', () => {
    const at = (needle) => page.indexOf(needle);
    const left = at('data-testid="dispensary-left"');
    const main = at('data-testid="dispensary-main"');
    const right = at('data-testid="dispensary-right"');
    assert.ok(left < main && main < right);

    for (const id of ['dispensary-patient', 'dispensary-allergies']) {
        assert.ok(
            at(`data-testid="${id}"`) > left &&
                at(`data-testid="${id}"`) < main,
            id,
        );
    }

    for (const id of [
        'add-medicine',
        'dispensary-services',
        'removed-lines',
        'dispensary-unsaved',
    ]) {
        assert.ok(
            at(`data-testid="${id}"`) > main &&
                at(`data-testid="${id}"`) < right,
            id,
        );
    }

    // Clinic operation (owner, 20 Dec 2026, from the prototype): the call bar opens the centre column.
    // Clinic operation (20 Dec 2026, from the prototype): the allergy question sits under the call bar too.
    for (const id of ['dispensary-actions', 'dispensary-call', 'otc-allergy']) {
        assert.ok(
            at(`data-testid="${id}"`) > main &&
                at(`data-testid="${id}"`) < right,
            id,
        );
    }

    for (const id of [
        'dispensary-summary',
        'dispensary-verify',
        'dispensary-complete-open',
    ]) {
        assert.ok(at(`data-testid="${id}"`) > right, id);
    }
});
