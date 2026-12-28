import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import {
    VITAL_ORDER,
    VITAL_RANGES,
    vitalRangeProblem,
} from '../../resources/js/lib/vital-ranges.ts';

const show = readFileSync('resources/js/pages/Clinical/Show.vue', 'utf8');
const plan = readFileSync(
    'resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue',
    'utf8',
);
const empty = Object.fromEntries(VITAL_ORDER.map((field) => [field, '']));

test('a vital sign that cannot be real is refused, a very ill or very small patient is not', () => {
    for (const [field, value] of [
        ['systolic_bp', '1200'],
        ['pulse_bpm', '3'],
        ['temperature_celsius', '99'],
        ['spo2_percent', '101'],
        ['weight_kg', '4000'],
    ]) {
        assert.ok(
            vitalRangeProblem(field, { ...empty, [field]: value }),
            field,
        );
    }

    for (const [field, value] of [
        ['systolic_bp', '60'],
        ['pulse_bpm', '210'],
        ['weight_kg', '2.8'],
        ['height_cm', '48'],
        ['temperature_celsius', ''],
    ]) {
        assert.ok(
            !vitalRangeProblem(field, { ...empty, [field]: value }),
            field,
        );
    }

    assert.match(
        vitalRangeProblem('diastolic_bp', {
            ...empty,
            systolic_bp: '80',
            diastolic_bp: '120',
        }),
        /lower than systolic/,
    );
});

test('the screen and the server hold the same limits', () => {
    const server = readFileSync('app/Domain/Clinical/VitalRanges.php', 'utf8');

    for (const field of VITAL_ORDER) {
        const { min, max } = VITAL_RANGES[field];
        const row = server.match(new RegExp(`'${field}' => \\[([^\\]]*)\\]`));
        assert.ok(row, field);
        const [low, high] = row[1].match(/[\d.]+/g).map(Number);
        assert.deepEqual([low, high], [min, max], field);
    }
});

test('Enter goes to the next vitals box and the last one saves', () => {
    for (const field of VITAL_ORDER) {
        assert.ok(show.includes(`data-vitals-field="${field}"`), field);
        assert.ok(show.includes(`enterVital('${field}')`), field);
    }
});

test('the medicine table shows stock and the earliest expiry, and ignores a slow answer to an earlier word', () => {
    for (const text of [
        'data-testid="medicine-results"',
        'In stock',
        'Expires first',
        'Out of stock',
        'thisSearch !== latestSearch',
        'No matches. Try another name or code.',
    ]) {
        assert.ok(plan.includes(text), text);
    }
});

test('one press records and reviews an allergy answer; only "Entered in error" still asks', () => {
    const bar = readFileSync(
        'resources/js/pages/Clinical/Partials/AllergyBar.vue',
        'utf8',
    );
    assert.match(
        bar,
        /recordNone = \(\) => send\('no-known', \{ \.\.\.version\(\), \.\.\.andReview\(\) \}\)/,
    );
    assert.match(
        bar,
        /transform\(\(data\) => \(\{ \.\.\.data, \.\.\.version\(\), \.\.\.andReview\(\) \}\)\)/,
    );
    assert.equal((bar.match(/<ClinicalSafetyConfirmDialog/g) ?? []).length, 1);
    assert.match(bar, /'allergy-entered-in-error'/);
    assert.match(plan, /href="#consultation-allergies"/);
});
