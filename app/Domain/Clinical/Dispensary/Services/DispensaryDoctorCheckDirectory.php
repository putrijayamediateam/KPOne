<?php

namespace App\Domain\Clinical\Dispensary\Services;

use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Dispensary\Models\DispensaryDoctorCheck;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * DSP-23: read-only history of the doctor's check, which the owner removed on 23 Dec 2026: who checked a case
 * instead of the doctor, shown on a completed case.
 *
 * Notes are encrypted and shown only to staff who already see the case; they never reach audit.
 */
final class DispensaryDoctorCheckDirectory
{
    /**
     * Daniel (DSP-23 look, change 4): after a CA Supervisor checks instead of the doctor, the case, the CA and the
     * doctor all see who checked, instead of whom, when and why. Null when the doctor checked or nobody has yet.
     *
     * @return array{outcome: string, by: ?string, doctor: ?string, at: ?string, overrideReason: ?string, overrideNote: ?string}|null
     */
    public function supervisorCheck(DispensaryCase $case, Branch $branch): ?array
    {
        $check = DispensaryDoctorCheck::query()->where('dispensary_case_id', $case->id)->where('checked_as', DispensaryDoctorCheck::AS_SUPERVISOR)->orderByDesc('id')->first();
        if (! $check) {
            return null;
        }
        $case->loadMissing('visit.assignedDoctor:id,name');

        return [
            'outcome' => $check->outcome,
            'by' => User::query()->whereKey($check->checked_by_user_id)->value('name'),
            'doctor' => $case->visit->assignedDoctor?->name,
            'at' => $this->time($check->checked_at, $branch),
            'overrideReason' => $check->override_reason,
            'overrideNote' => $check->override_note_encrypted,
        ];
    }

    /** "10:42" today, otherwise "20 Nov 2026, 10:42" (Daniel, note 5). */
    public function time(mixed $value, Branch $branch): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $local = CarbonImmutable::parse($value)->setTimezone($branch->timezone);

        return $local->isSameDay(now()->setTimezone($branch->timezone)) ? $local->format('g:i A') : $local->format('j M Y, g:i A');
    }
}
