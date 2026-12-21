<?php

namespace App\Domain\Clinical\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Clinic operation (owner, 21 Dec 2026, Diagnosis design A): the doctor's own five most-used diagnoses of the last
 * year, as one-tap chips on the consultation page. Read only; only the doctor's own encounters are counted.
 */
final class FrequentDiagnoses
{
    /** @return list<array{text:string,code:?string,codeSystem:?string}> */
    public function forDoctor(User $doctor, int $limit = 5): array
    {
        $rows = DB::table('encounter_diagnoses as d')
            ->join('clinical_encounters as e', 'e.id', '=', 'd.clinical_encounter_id')
            ->where('d.organisation_id', $doctor->organisation_id)
            ->where('e.attending_clinician_user_id', $doctor->id)
            ->where('d.created_at', '>=', now()->subYear())
            ->groupByRaw('LOWER(TRIM(d.diagnosis_text))')
            ->orderByRaw('COUNT(*) DESC, MIN(d.diagnosis_text)')
            ->limit($limit)
            ->selectRaw('MIN(d.diagnosis_text) AS text, MAX(d.diagnosis_code) AS code, MAX(d.code_system) AS code_system')
            ->get();

        return array_values($rows->map(fn (object $row): array => [
            'text' => (string) $row->text,
            'code' => $row->code !== null && $row->code_system !== null ? (string) $row->code : null,
            'codeSystem' => $row->code !== null && $row->code_system !== null ? (string) $row->code_system : null,
        ])->all());
    }
}
