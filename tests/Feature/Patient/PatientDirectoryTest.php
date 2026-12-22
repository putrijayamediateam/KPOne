<?php

namespace Tests\Feature\Patient;

use App\Domain\Identity\Models\StaffProfile;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\Department;
use Tests\Support\StaffBranchAssignmentBootstrapper;

class PatientDirectoryTest extends PatientTestCase
{
    public function test_directory_is_search_only_post_paginated_and_minimized(): void
    {
        $director = $this->actor();
        $patient = $this->createPatient($director, [
            'identifiers' => [['identifier_type' => 'nric', 'value' => '900101011234']],
        ]);
        $ca = $this->actor('ca');

        $this->actingAs($ca)->get(route('patients.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Patient/Index')->missing('patients')->where('today', null));

        $response = $this->actingAs($ca)->postJson(route('patients.search'), [
            'query' => 'Synthetic Patient',
            'search_type' => 'name',
        ])->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.patientNumber', $patient->patient_number)
            ->assertJsonPath('data.0.identifier.maskedValue', '******-**-1234')
            ->assertJsonMissingPath('data.0.id')
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.0.address')
            ->assertJsonMissingPath('data.0.identifiers.0.normalized_value');

        $this->assertStringNotContainsString('900101011234', $response->getContent());
        $this->assertStringNotContainsString('synthetic.patient@kpone.test', $response->getContent());
        $this->actingAs($ca)->get('/patients/search?query=900101011234')->assertNotFound();
    }

    public function test_identity_search_is_exact_and_post_body_only(): void
    {
        $director = $this->actor();
        $this->createPatient($director, [
            'identifiers' => [['identifier_type' => 'passport', 'issuing_country_code' => 'MY', 'value' => 'Syn P 123']],
        ]);

        $this->actingAs($this->actor('resident_doctor'))->postJson(route('patients.search'), [
            'query' => 'syn p 123',
            'search_type' => 'passport',
            'issuing_country_code' => 'my',
        ])->assertOk()->assertJsonPath('total', 1);
    }

    public function test_branch_assignment_does_not_limit_authorized_organisation_search(): void
    {
        $director = $this->actor();
        $this->createPatient($director);
        $ca = $this->actor('ca');
        $branch = Branch::query()->where('organisation_id', $this->organisation->id)->firstOrFail();
        $profile = new StaffProfile;
        $profile->forceFill([
            'user_id' => $ca->id,
            'department_id' => Department::query()->where('organisation_id', $this->organisation->id)->firstOrFail()->id,
        ])->save();
        StaffBranchAssignmentBootstrapper::create($profile, $branch, ['is_primary' => true]);

        $this->actingAs($ca)->postJson(route('patients.search'), [
            'query' => 'Synthetic Patient',
            'search_type' => 'name',
        ])->assertOk()->assertJsonPath('total', 1);
    }

    public function test_search_requires_meaningful_input_and_has_private_no_store_headers(): void
    {
        $ca = $this->actor('ca');
        $this->actingAs($ca)->postJson(route('patients.search'), ['query' => 'ab', 'search_type' => 'name'])
            ->assertUnprocessable()->assertJsonValidationErrors('query');
        $response = $this->actingAs($ca)->get(route('patients.index'));
        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function test_name_search_treats_like_metacharacters_as_literals(): void
    {
        $director = $this->actor();
        $this->createPatient($director);
        $ca = $this->actor('ca');

        foreach (['%%%', '___', 'Syn%'] as $query) {
            $this->actingAs($ca)->postJson(route('patients.search'), [
                'query' => $query,
                'search_type' => 'name',
            ])->assertOk()->assertJsonPath('total', 0);
        }

        $this->actingAs($ca)->postJson(route('patients.search'), [
            'query' => 'Synthetic',
            'search_type' => 'name',
        ])->assertOk()->assertJsonPath('total', 1);
    }

    public function test_rebuilt_patients_pages_carry_the_recent_list_record_summary_and_merge_tab_props(): void
    {
        // Rebuild page 7 (owner, 22 Dec 2026): the left pane's recent list, the record's fact tiles and the Merge
        // requests tab under the same Patients header.
        $director = $this->actor();
        $patient = $this->createPatient($director);

        $this->actingAs($director)->get(route('patients.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Patient/Index')->has('recent')->has('frameCounts'));

        $this->actingAs($director)->get(route('patients.show', $patient))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Patient/Show')
                ->has('summary.visitsThisYear')
                ->where('summary.lastVisit', null)
                ->has('summary.phone')
                ->has('recent')
                ->where('canSeeMergeRequests', true));

        $this->actingAs($director)->get(route('patient-merges.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Patient/MergeRequests')
                ->has('frameCounts')
                ->where('canSeeMergeRequests', true)
                ->missing('directory'));
    }

    public function test_the_director_sees_allergies_on_the_record_and_each_view_is_audited_without_values(): void
    {
        // Rebuild page 7 (owner, 22 Dec 2026, "dua2 nak"): through the Director's read-only consultation view.
        $director = $this->actor();
        $patient = $this->createPatient($director);
        $this->assertFalse($director->can('allergies.view.own'));

        $this->actingAs($director)->get(route('patients.show', $patient))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('summary.allergies', []));

        $log = \Illuminate\Support\Facades\DB::table('audit_logs')->where('event', 'patient.allergies.viewed')->sole();
        $this->assertSame($director->id, (int) $log->actor_user_id);
        $this->assertSame(['ids' => ['patient' => $patient->patient_number]], json_decode($log->metadata, true));

        $doctor = $this->actor('resident_doctor');
        $this->actingAs($doctor)->get(route('patients.show', $patient))->assertOk();
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('audit_logs')->where('event', 'patient.allergies.viewed')->count());
    }
}
