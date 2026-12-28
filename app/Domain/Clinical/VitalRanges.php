<?php

namespace App\Domain\Clinical;

/**
 * Owner, 28 Dec 2026: a vital sign that cannot be real (a typing slip) is refused, in Consultation and Triage. Wide on
 * purpose: a baby or a very ill patient must still be recordable. Kept in step with resources/js/lib/vital-ranges.ts.
 */
final class VitalRanges
{
    /** @var array<string, array{0: int|float, 1: int|float}> */
    public const RANGES = [
        'systolic_bp' => [30, 300],
        'diastolic_bp' => [10, 200],
        'pulse_bpm' => [20, 300],
        'temperature_celsius' => [25, 45],
        'spo2_percent' => [30, 100],
        'weight_kg' => [0.5, 400],
        'height_cm' => [20, 250],
    ];

    private const LABELS = [
        'systolic_bp' => ['Systolic BP', ''],
        'diastolic_bp' => ['Diastolic BP', ''],
        'pulse_bpm' => ['Pulse', ' bpm'],
        'temperature_celsius' => ['Temperature', ' °C'],
        'spo2_percent' => ['SpO₂', '%'],
        'weight_kg' => ['Weight', ' kg'],
        'height_cm' => ['Height', ' cm'],
    ];

    public static function rule(string $field): string
    {
        return 'between:'.implode(',', self::RANGES[$field]);
    }

    /** @return array<string, string> */
    public static function messages(string $prefix = ''): array
    {
        $messages = [$prefix.'diastolic_bp.lt' => 'Diastolic BP must be lower than systolic BP.'];
        foreach (self::RANGES as $field => [$min, $max]) {
            [$label, $unit] = self::LABELS[$field];
            $messages[$prefix.$field.'.between'] = "{$label} must be {$min} to {$max}{$unit}.";
        }

        return $messages;
    }
}
