<?php

namespace App\Domain\Patient\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Models\PatientAllergyProfile;
use App\Domain\Clinical\Models\PatientAllergyRecord;
use App\Domain\Clinical\Services\ConsultationReviewService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Patient\Models\Patient;
use App\Domain\Shared\PrintedPhone;
use App\Domain\Shared\ReadOnlyReviewAudit;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Rebuild page 7 (owner, 22 Dec 2026): the facts on the prototype's patient card and its Visits tab. Read only.
 * Each part follows the permission that already shows it elsewhere:
 * - visits, last visit and visits this year: visits.view.branch, active branch only (as PatientVisitListService);
 * - the diagnosis of a past visit: visits.history.view.branch;
 * - allergy names: whoever records or reviews allergies (allergies.record_otc.branch or allergies.view.own), and the
 *   Director through consultations.view_readonly.organisation, audited as patient.allergies.viewed;
 * - bill amounts and pay later still owed: outstanding.view.branch, active branch only.
 * A part the viewer may not see is null, never guessed.
 */
final class PatientProfileSummaryService
{
    public const VISIT_LIMIT = 10;

    public function __construct(private readonly BranchAccessService $branches) {}

    /**
     * Staff who record or review allergies see them. Rebuild page 7 (owner, 22 Dec 2026): the Director also sees them
     * through the Director's existing read-only consultation view, and each such view is audited (no values kept).
     */
    /** @return list<string>|null */
    private function allergiesFor(User $actor, Patient $patient, ?Branch $branch): ?array
    {
        if ($actor->canAny(['allergies.record_otc.branch', 'allergies.view.own'])) {
            return $this->allergies($patient);
        }
        if (! $actor->can(ConsultationReviewService::PERMISSION)) {
            return null;
        }
        app(ReadOnlyReviewAudit::class)->record($actor, 'patient.allergies.viewed', $patient, ['patient' => $patient->patient_number], $branch);

        return $this->allergies($patient);
    }

    /** @return array<string, mixed> */
    public function forPatient(User $actor, Patient $patient): array
    {
        $branch = $this->branches->activeBranch($actor);
        $ids = PatientMergeLinks::groupIds($patient->id);
        $seesVisits = $branch !== null && $actor->can('visits.view.branch') && $this->branches->canView($actor, $branch);
        $seesMoney = $branch !== null && $actor->can('outstanding.view.branch') && $this->branches->canView($actor, $branch);
        $seesHistory = $actor->can('visits.history.view.branch');

        $summary = [
            'phone' => PrintedPhone::format($patient->mobile_phone),
            'allergies' => $this->allergiesFor($actor, $patient, $branch),
            'lastVisit' => null,
            'visitsThisYear' => null,
            'payLaterOwedSen' => null,
            'visits' => null,
        ];
        if ($seesMoney) {
            $summary['payLaterOwedSen'] = (int) DB::table('patient_receivables as r')->join('invoices as i', 'i.id', '=', 'r.invoice_id')
                ->where('r.organisation_id', $actor->organisation_id)->where('r.branch_id', $branch->id)
                ->whereIn('i.patient_id', $ids)->where('r.status', 'approved')->whereNotNull('r.current_invoice_guard')->sum('r.remaining_sen');
        }
        if (! $seesVisits) {
            return $summary;
        }

        $base = Visit::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->whereIn('patient_id', $ids)->where('status', '!=', Visit::STATUS_CANCELLED);
        $yearStart = now($branch->timezone)->startOfYear()->utc();
        $summary['visitsThisYear'] = (clone $base)->where('registered_at', '>=', $yearStart)->count();
        $todayStart = now($branch->timezone)->startOfDay()->utc();
        $visits = (clone $base)->with(['assignedDoctor:id,name', 'queueEntry', 'clinicalEncounter.diagnoses'])
            ->orderByDesc('registered_at')->orderByDesc('id')->limit(self::VISIT_LIMIT)->get();
        $amounts = $seesMoney && $visits->isNotEmpty()
            ? DB::table('invoices')->where('organisation_id', $actor->organisation_id)->where('status', 'finalized')
                ->whereIn('visit_id', $visits->pluck('id'))->whereColumn('current_visit_guard', 'visit_id')
                ->selectRaw('visit_id, kpone_invoice_payable(id) as payable')->pluck('payable', 'visit_id')->all()
            : [];

        $summary['visits'] = array_values($visits->map(function (Visit $visit) use ($branch, $seesHistory, $todayStart, $amounts): array {
            $today = $visit->registered_at->greaterThanOrEqualTo($todayStart);
            $diagnosis = $seesHistory
                ? $visit->clinicalEncounter?->diagnoses->sortByDesc('is_primary')->first()?->diagnosis_text : null;
            $line = $today
                ? 'Today · '.$this->status($visit)
                : implode(' · ', array_filter([self::doctor($visit->assignedDoctor?->name), $diagnosis]));

            return [
                'visitNumber' => $visit->visit_number,
                'date' => $visit->registered_at->setTimezone($branch->timezone)->format('j M Y'),
                'line' => $line,
                'amountSen' => isset($amounts[$visit->id]) ? (int) $amounts[$visit->id] : null,
            ];
        })->all());
        $last = $visits->first(fn (Visit $visit): bool => $visit->registered_at->lessThan($todayStart)) ?? $visits->first();
        if ($last) {
            $summary['lastVisit'] = $last->registered_at->setTimezone($branch->timezone)->format('j M Y')
                .($last->assignedDoctor ? ', '.self::doctor($last->assignedDoctor->name) : '');
        }

        return $summary;
    }

    /** @return list<string> */
    private function allergies(Patient $patient): array
    {
        $profile = PatientAllergyProfile::query()->where('patient_id', $patient->id)
            ->where('organisation_id', $patient->organisation_id)->first();

        return $profile === null ? [] : array_values(PatientAllergyRecord::query()
            ->where('patient_allergy_profile_id', $profile->id)
            ->where('status', PatientAllergyRecord::STATUS_ACTIVE)
            ->orderBy('allergen_text')->limit(5)->pluck('allergen_text')->all());
    }

    private function status(Visit $visit): string
    {
        return match (true) {
            $visit->status === Visit::STATUS_COMPLETED => 'Completed',
            $visit->queueEntry?->status === 'serving' => 'Serving Now',
            $visit->queueEntry?->status === 'waiting' => 'Waiting',
            default => 'In the clinic',
        };
    }

    private static function doctor(?string $name): string
    {
        $name = trim((string) $name);

        return $name === '' ? 'No doctor' : (preg_match('/^dr\.?\s/i', $name) ? $name : "Dr. {$name}");
    }
}
