// Owner, 28 Dec 2026: a vital sign that cannot be real (a typing slip such as BP 1200) is refused. The ranges are wide
// on purpose, so a baby or a very ill patient can still be recorded; what is worrying is the triage guideline's job.
// The server holds the same numbers (app/Domain/Clinical/VitalRanges.php), and a test keeps the two in step.
import type { ReadingShape } from '@/lib/triage-reading';
import type { VitalsField } from '@/lib/vitals-from-note';

type VitalRange = ReadingShape & { min: number; label: string; unit: string };

export const VITAL_RANGES: Record<VitalsField, VitalRange> = {
    systolic_bp: {
        min: 30,
        max: 300,
        places: 0,
        label: 'Systolic BP',
        unit: '',
    },
    diastolic_bp: {
        min: 10,
        max: 200,
        places: 0,
        label: 'Diastolic BP',
        unit: '',
    },
    pulse_bpm: { min: 20, max: 300, places: 0, label: 'Pulse', unit: ' bpm' },
    temperature_celsius: {
        min: 25,
        max: 45,
        places: 1,
        label: 'Temperature',
        unit: ' °C',
    },
    spo2_percent: { min: 30, max: 100, places: 1, label: 'SpO₂', unit: '%' },
    weight_kg: { min: 0.5, max: 400, places: 2, label: 'Weight', unit: ' kg' },
    height_cm: { min: 20, max: 250, places: 1, label: 'Height', unit: ' cm' },
};
/** The order the boxes stand in, which Enter follows. */
export const VITAL_ORDER: VitalsField[] = [
    'systolic_bp',
    'diastolic_bp',
    'temperature_celsius',
    'pulse_bpm',
    'spo2_percent',
    'weight_kg',
    'height_cm',
];

export const vitalRangeProblem = (
    field: VitalsField,
    vitals: Record<VitalsField, number | string | null>,
): string => {
    const value = vitals[field];

    if (value === null || value === '') {
        return '';
    }

    const { min, max, label, unit } = VITAL_RANGES[field];
    const reading = Number(value);

    if (!(reading >= min && reading <= max)) {
        return `${label} must be ${min} to ${max}${unit}.`;
    }

    const systolic = vitals.systolic_bp;

    return field === 'diastolic_bp' && systolic && reading >= Number(systolic)
        ? 'Diastolic BP must be lower than systolic BP.'
        : '';
};
