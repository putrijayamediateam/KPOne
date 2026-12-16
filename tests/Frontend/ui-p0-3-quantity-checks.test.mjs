import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import {
    QUANTITY_FORMAT_PROBLEM,
    quantityProblem,
} from '../../resources/js/lib/quantity-check.ts';

// UI-P0-3 (UI consistency audit 15 Dec 2026, item S-02): Dispensary quantity boxes show the server's own rule as
// you type: a number of up to 9 digits and 3 decimals, and above zero where the server requires it.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const ZERO = 'above zero';

test('the check matches the server regex and its above-zero rule', () => {
    for (const fine of [
        '',
        '  ',
        '1',
        '1.5',
        '1.000',
        '0.001',
        '999999999.999',
        ' 2 ',
    ]) {
        assert.equal(quantityProblem(fine, ZERO), '', fine);
    }

    for (const bad of [
        '-1',
        'abc',
        '1.2345',
        '1,5',
        '.5',
        '1.',
        '1e3',
        '1000000000',
    ]) {
        assert.equal(quantityProblem(bad, ZERO), QUANTITY_FORMAT_PROBLEM, bad);
    }

    assert.equal(quantityProblem('0', ZERO), ZERO);
    assert.equal(quantityProblem('0.000', ZERO), ZERO);
    // A service you edit may be 0 (not performed).
    assert.equal(quantityProblem('0', null), '');
});

test('the medicine quantity box shows the dispensing message and marks itself invalid', () => {
    const field = read(
        'resources/js/components/dispensary/PackQuantityField.vue',
    );
    assert.match(
        field,
        /quantityProblem\(\s*quantity\.value,\s*'Enter a quantity above zero, or remove the medicine from the list\.',?\s*\)/,
    );
    assert.match(field, /:aria-invalid="baseError !== '' \|\| undefined"/);
    assert.match(field, /data-testid="quantity-error"/);
});

test('the service boxes use the server rule: 0 allowed when editing, above zero when adding', () => {
    const show = read('resources/js/pages/Dispensary/Show.vue');
    assert.match(
        show,
        /quantityProblem\(\s*serviceAdd\.quantity,\s*'Enter a quantity above zero for a service you add\.',?\s*\)/,
    );
    assert.match(
        show,
        /quantityProblem\(\s*serviceForms\[line\.publicId\]\s*\.quantity,\s*null,?\s*\)/,
    );
});
