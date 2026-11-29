<?php

namespace Tests\Feature\Clinical\Triage;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Models\PatientAllergyProfile;
use App\Domain\Clinical\Models\PatientAllergyRecord;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SyntheticVisitCompletion;

/**
 * CL3 (owner, 29 Nov 2026): the triage form shows the queue board's patient card (Q-16c) for the same people, with the same
 * fields, masking and read-only audit. Synthetic data only.
 */
class TriagePatientCardTest extends TriageTestCase
{
    public function test_the_ca_sees_age_sex_allergies_who_pays_reason_and_last_visit_and_no_identifier(): void
    {
        // Hand-checked: born 15 Jun 1990, seen on 1 Dec 2026 in Kuala Lumpur, so the patient is 36.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', $this->branch->timezone));
        $this->approvedGuideline();
        $ca = $this->actor('ca');
        $patient = $this->patient($ca, ['date_of_birth' => '1990-06-15', 'sex' => 'female']);
        $earlier = SyntheticVisitCompletion::complete($this->register($ca, $patient, ['visit_type' => 'consultation', 'assigned_doctor_user_id' => $this->doctor()->id, 'visit_reason' => 'Synthetic earlier reason']));
        $visit = $this->register($ca, $patient, ['visit_type' => 'consultation', 'assigned_doctor_user_id' => $this->doctor()->id, 'visit_reason' => 'Synthetic fever', 'confirm_repeat' => true]);
        $this->send($ca, $visit);
        $profile = PatientAllergyProfile::factory()->create(['patient_id' => $patient->id, 'status' => PatientAllergyProfile::STATUS_HAS_ALLERGIES, 'reviewed_at' => now()->utc(), 'reviewed_by_user_id' => User::query()->value('id')]);
        PatientAllergyRecord::factory()->create(['patient_allergy_profile_id' => $profile->id, 'allergen_text' => 'Penicillin']);
        PatientAllergyRecord::factory()->create(['patient_allergy_profile_id' => $profile->id, 'allergen_text' => 'Wrongly entered', 'status' => PatientAllergyRecord::STATUS_ENTERED_IN_ERROR, 'entered_in_error_at' => now()->utc(), 'entered_in_error_by_user_id' => $profile->updated_by_user_id]);

        $this->selectBranch($ca);
        $response = $this->get(route('visits.triage.show', $visit))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Triage/Show')
            ->where('patient.ageYears', 36)
            ->where('patient.sex', 'female')
            ->where('patient.allergyStatus', 'has_allergies')
            ->where('patient.allergies', ['Penicillin'])
            ->where('patient.coverageLabel', 'Self-pay')
            ->where('patient.memberReference', null)
            ->where('patient.reason', 'Synthetic fever')
            ->where('patient.lastVisit.visitNumber', $earlier->visit_number)
            ->missing('patient.triage')
            ->missing('patient.lastBp')
            ->missing('patient.dateOfBirth'));

        $props = json_encode($response->viewData('page')['props']['patient']);
        $this->assertStringNotContainsString('1990-06-15', (string) $props);
        $this->assertStringNotContainsString($patient->patient_number, (string) $props);
    }

    public function test_each_get_writes_one_values_free_audit_row_and_head_writes_none(): void
    {
        $this->approvedGuideline();
        [$ca, $visit] = $this->waitingFixture();
        $before = AuditLog::query()->where('event', 'queue.details_viewed')->count();

        $this->selectBranch($ca);
        $this->get(route('visits.triage.show', $visit))->assertOk();
        $this->assertSame($before + 1, AuditLog::query()->where('event', 'queue.details_viewed')->count());
        $log = AuditLog::query()->where('event', 'queue.details_viewed')->latest('id')->firstOrFail();
        $this->assertSame(['ids' => ['visit' => $visit->id, 'patient' => $visit->patient_id]], $log->metadata);

        $this->call('HEAD', route('visits.triage.show', $visit));
        $this->assertSame($before + 1, AuditLog::query()->where('event', 'queue.details_viewed')->count());
    }

    public function test_the_card_follows_the_form_scope_other_roles_and_branches_see_nothing(): void
    {
        $this->approvedGuideline();
        [$ca, $visit] = $this->waitingFixture();
        $before = AuditLog::query()->where('event', 'queue.details_viewed')->count();

        foreach (['resident_doctor', 'director', 'finance_officer', 'panel_officer'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->get(route('visits.triage.show', $visit))->assertForbidden();
        }
        $otherBranch = Branch::query()->where('organisation_id', $this->organisation->id)->where('code', '<>', 'CHERAS')->firstOrFail();
        $other = $this->actor('ca', $otherBranch);
        $this->selectBranch($other, $otherBranch);
        $this->get(route('visits.triage.show', $visit))->assertNotFound();

        $this->assertSame($before, AuditLog::query()->where('event', 'queue.details_viewed')->count());

        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $this->get(route('visits.triage.show', $visit))->assertOk()->assertInertia(fn (Assert $page) => $page->has('patient.sex'));
    }

    public function test_a_read_only_form_for_an_otc_visit_has_no_card_and_writes_no_audit(): void
    {
        $this->approvedGuideline();
        $ca = $this->actor('ca');
        $otc = $this->register($ca, $this->patient($ca), ['visit_type' => 'otc', 'assigned_doctor_user_id' => null]);
        $before = AuditLog::query()->where('event', 'queue.details_viewed')->count();

        $this->selectBranch($ca);
        $this->get(route('visits.triage.show', $otc))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('readOnly', 'Triage is only for a registered consultation in the queue.')
            ->where('patient', null));
        $this->assertSame($before, AuditLog::query()->where('event', 'queue.details_viewed')->count());
    }

    public function test_if_the_audit_cannot_be_written_the_form_still_opens_without_the_card(): void
    {
        $this->approvedGuideline();
        [$ca, $visit] = $this->waitingFixture();
        $this->app->instance(AuditRecorder::class, new class extends AuditRecorder
        {
            public function record(string $event, ?Model $subject = null, array $metadata = [], ?User $actor = null, ?Branch $branch = null, ?int $organisationId = null): ?AuditLog
            {
                return null;
            }
        });

        $this->selectBranch($ca);
        $this->get(route('visits.triage.show', $visit))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Triage/Show')
            ->where('patient', null)
            ->where('visit.visitNumber', $visit->visit_number));
    }
}
