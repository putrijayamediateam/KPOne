<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Services\ClinicalEncounterDirectoryService;
use App\Domain\Clinical\Services\ClinicalEncounterService;
use App\Domain\Clinical\Services\CompleteConsultationService;
use App\Domain\Clinical\Services\ConsultationHoldService;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\Services\QueueEntryService;
use App\Domain\Visit\Models\Panel;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

class ClinicalEncounterDirectoryTest extends ClinicalTestCase
{
    public function test_detail_projection_is_minimized_private_and_derives_bmi(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $encounter = $this->startEncounter($doctor, $visit, $queue);
        app(ClinicalEncounterService::class)->update($doctor, $visit, $this->aggregate($encounter));

        $this->selectBranch($doctor);
        $response = $this->get(route('encounters.show', $visit));

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $response
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clinical/Show')
                ->where('clinical.patient.patientNumber', $visit->patient->patient_number)
                ->where('clinical.vitals.bmi', 23.4)
                ->where('clinical.queue.status', 'serving')
                ->where('clinical.visit.registrationReason', 'Synthetic Queue reason')
                ->where('clinical.visit.registrationReasons.primary', 'Synthetic Queue reason')
                ->where('clinical.allergies.status', 'unknown')
                ->where('clinical.allergies.profileLockVersion', null)
                ->where('clinical.allergies.records', [])
                ->where('clinical.problems.active', [])
                ->where('clinical.hold.canHold', true)
                ->where('clinical.hold.canResume', false)
                ->missing('clinical.limitations')
                ->missing('clinical.patient.mobilePhone')
                ->missing('clinical.patient.identifiers')
                ->missing('clinical.visit.coverageMemberReference')
                ->missing('clinical.queue.id')
                ->missing('clinical.encounter.id'));
    }

    public function test_payment_badge_uses_the_visit_snapshot_without_member_or_financial_data(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->selectBranch($doctor);
        $this->get(route('encounters.show', $visit))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clinical.visit.isPanel', false)
                ->where('clinical.visit.paymentMethodLabel', 'Self-pay'));

        // Controlled synthetic fixture; the label is the registered snapshot, not a live Panel lookup.
        $panel = Panel::factory()->create(['organisation_id' => $visit->organisation_id, 'name' => 'Synthetic Renamed Panel']);
        $visit->forceFill([
            'panel_id' => $panel->id,
            'coverage_type' => 'panel',
            'coverage_panel_name_snapshot' => 'Synthetic Registered Panel',
        ])->save();
        $this->get(route('encounters.show', $visit))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clinical.visit.isPanel', true)
                ->where('clinical.visit.paymentMethodLabel', 'Synthetic Registered Panel')
                ->missing('clinical.visit.coverageMemberReference')
                ->missing('clinical.visit.panelId')
                ->missing('clinical.visit.invoice'));
    }

    public function test_hold_and_resume_are_not_offered_once_the_consultation_reaches_awaiting_billing(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $encounter = $this->startEncounter($doctor, $visit, $queue);

        app(CompleteConsultationService::class)->complete($doctor, $visit, [
            'expected_branch_id' => $visit->branch_id,
            'visit_lock_version' => $visit->refresh()->lock_version,
            'queue_lock_version' => $queue->refresh()->lock_version,
            'encounter_lock_version' => $encounter->refresh()->lock_version,
            'lock_version' => null,
            'service_deliveries' => [],
        ]);
        $this->assertSame('removed', $queue->refresh()->status);
        $this->assertSame('sent_to_billing', $queue->removal_reason);

        $this->selectBranch($doctor);
        $this->get(route('encounters.show', $visit))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clinical/Show')
                ->where('clinical.hold.isHeld', false)
                ->where('clinical.hold.canHold', false)
                ->where('clinical.hold.canResume', false));
    }

    public function test_history_is_bounded_and_carries_only_structural_metadata_plus_the_primary_diagnosis_and_blood_pressure(): void
    {
        [$doctor, $ca, $currentVisit, $currentQueue] = $this->servingFixture();
        $current = $this->startEncounter($doctor, $currentVisit, $currentQueue);
        $this->holdEncounter($doctor, $currentVisit, $currentQueue, $current);
        for ($index = 0; $index < 18; $index++) {
            $visit = $this->consultationVisit($ca, $doctor);
            $visit->forceFill(['patient_id' => $currentVisit->patient_id])->save();
            $queue = $this->send($ca, $visit);
            $this->selectBranch($doctor);
            $queue = app(QueueEntryService::class)->call($doctor, $visit, [
                'expected_branch_id' => $visit->branch_id,
                'visit_lock_version' => $visit->lock_version,
                'queue_lock_version' => $queue->lock_version,
            ]);
            $history = $this->startEncounter($doctor, $visit->refresh(), $queue);
            app(ClinicalEncounterService::class)->update($doctor, $visit, $this->aggregate($history, [
                'clinical_note' => 'Synthetic historical private note '.$index,
            ]));
            $this->holdEncounter($doctor, $visit, $queue, $history);
            app(ConsultationHoldService::class)->resume($doctor, $visit, [
                'expected_branch_id' => $visit->branch_id,
                'visit_lock_version' => $visit->refresh()->lock_version,
                'queue_lock_version' => $queue->refresh()->lock_version,
                'encounter_lock_version' => $history->refresh()->lock_version,
                'idempotency_key' => (string) Str::uuid(),
            ]);
            $queue->refresh()->forceFill([
                'status' => QueueEntry::STATUS_REMOVED,
                'removed_at' => now()->utc(),
                'removal_reason' => 'sent_to_billing',
                'lock_version' => $queue->lock_version + 1,
            ])->save();
        }

        $detail = app(ClinicalEncounterDirectoryService::class)->detail($doctor, $currentVisit);

        $this->assertCount(15, $detail['history']);
        $this->assertSame(
            ['startedAt', 'branch', 'attendingClinician', 'status', 'visitReason', 'primaryDiagnosis', 'bloodPressure', 'viewUrl', 'invoiceUrl'],
            array_keys($detail['history'][0]),
        );
        $this->assertSame('Synthetic Queue reason', $detail['history'][0]['visitReason']);
        $this->assertStringContainsString('/encounter/history', $detail['history'][0]['viewUrl']);
        $encoded = json_encode($detail['history'], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('historical private note', $encoded);
        // Owner decision 29 Nov (CL3): the list carries the primary diagnosis and the blood pressure, and no other clinical field.
        $this->assertSame('Synthetic diagnosis alpha', $detail['history'][0]['primaryDiagnosis']);
        $this->assertSame(['systolic' => 120, 'diastolic' => 80], $detail['history'][0]['bloodPressure']);
        foreach (['pulse', 'temperature', 'spo2', 'weight', 'height', 'bmi', 'diagnosisCode', 'codeSystem', 'treatment'] as $otherClinicalKey) {
            $this->assertStringNotContainsStringIgnoringCase($otherClinicalKey, $encoded);
        }
        foreach (['clinicalNote', 'vitals', 'diagnoses', 'registrationReason', 'lockVersion', 'id'] as $forbiddenKey) {
            $this->assertStringNotContainsString('"'.$forbiddenKey.'"', $encoded);
        }
    }

    public function test_patient_master_permission_alone_cannot_obtain_clinical_history(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $actor = $this->actor('technical_admin');
        $actor->givePermissionTo(Permission::findOrCreate('patients.view.organisation', 'web'));
        $this->selectBranch($actor);

        $this->get(route('encounters.show', $visit))->assertForbidden();
        $this->actingAs($actor)->get(route('patients.show', $visit->patient))->assertOk()
            ->assertDontSee('Structured allergy')
            ->assertDontSee('Synthetic clinical note');
    }

    public function test_another_doctor_receives_none_of_the_history_summaries(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $other = $this->actor('resident_doctor');
        $this->selectBranch($other);

        $response = $this->get(route('encounters.show', $visit));

        $this->assertContains($response->status(), [403, 404]);
        $this->assertStringNotContainsString('primaryDiagnosis', (string) $response->getContent());
        $this->assertStringNotContainsString('bloodPressure', (string) $response->getContent());
    }

    public function test_global_audit_projection_neutralizes_clinical_subject_and_values(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $encounter = $this->startEncounter($doctor, $visit, $queue);
        app(ClinicalEncounterService::class)->update($doctor, $visit, $this->aggregate($encounter));
        $technical = $this->actor('technical_admin');
        $this->selectBranch($technical);

        $this->get(route('audit-logs.index'))->assertOk()
            ->assertSee('Clinical record')
            ->assertDontSee($visit->patient->full_name)
            ->assertDontSee($visit->visit_number)
            ->assertDontSee('Synthetic clinical note')
            ->assertDontSee('Synthetic diagnosis alpha');
    }
}
