<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Patient\Models\Patient;
use App\Domain\Patient\Services\PatientDirectoryService;
use App\Domain\Patient\Services\PatientGuardianService;
use App\Domain\Patient\Services\PatientVisitListService;
use Illuminate\Http\Request;

/**
 * The Patient profile drawn blurred and inert behind the Register visit popup when it is opened from that profile
 * (page review, owner 4 Dec 2026), and only for an account that may open the profile.
 */
trait PatientProfileProps
{
    /** @return array<string, mixed>|null */
    protected function patientProfileBackdropProps(Request $request, ?string $patientNumber): ?array
    {
        $actor = $request->user();
        $patient = is_string($patientNumber) && $patientNumber !== ''
            ? Patient::query()->where('patient_number', $patientNumber)->first()
            : null;

        if (! $patient || $patient->isMergedAway() || ! $actor->can('view', $patient)) {
            return null;
        }

        return [
            'patient' => app(PatientDirectoryService::class)->detail($actor, $patient),
            'visits' => app(PatientVisitListService::class)->forPatient($actor, $patient),
            'mergedGuardian' => app(PatientGuardianService::class)->mergedFallback($patient),
            'history' => null,
        ];
    }
}
