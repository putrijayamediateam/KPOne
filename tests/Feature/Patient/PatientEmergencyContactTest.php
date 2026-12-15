<?php

namespace Tests\Feature\Patient;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Patient\Models\Patient;
use App\Domain\Patient\Models\RegistrationSetting;
use App\Domain\Patient\Services\PatientAdministrationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Page review (owner, 4 Dec 2026): name, relation and phone, required on Create patient, all three or none. */
class PatientEmergencyContactTest extends PatientTestCase
{
    public function test_create_patient_stores_the_emergency_contact_with_a_normalised_phone(): void
    {
        $ca = $this->actor('ca');
        $this->actingAs($ca)->post(route('patients.store'), $this->patientAttributes())->assertRedirect();

        $patient = Patient::query()->sole();
        $this->assertSame('Synthetic Emergency Contact', $patient->emergency_contact_name);
        $this->assertSame('sibling', $patient->emergency_contact_relationship);
        $this->assertSame('+60123456700', $patient->emergency_contact_phone);
    }

    public function test_create_patient_requires_all_three_details(): void
    {
        $ca = $this->actor('ca');
        $this->actingAs($ca)->post(route('patients.store'), $this->patientAttributes([
            'emergency_contact_name' => '', 'emergency_contact_relationship' => '', 'emergency_contact_phone' => '',
        ]))->assertSessionHasErrors(['emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_phone']);

        $without = $this->patientAttributes();
        unset($without['emergency_contact_name'], $without['emergency_contact_relationship'], $without['emergency_contact_phone']);
        $this->post(route('patients.store'), $without)->assertSessionHasErrors('emergency_contact_name');

        $this->post(route('patients.store'), $this->patientAttributes(['emergency_contact_relationship' => 'neighbour']))
            ->assertSessionHasErrors('emergency_contact_relationship');
        $this->post(route('patients.store'), $this->patientAttributes(['emergency_contact_phone' => '12']))
            ->assertSessionHasErrors('emergency_contact_phone');
        $this->assertDatabaseCount('patients', 0);
    }

    public function test_other_creation_paths_may_leave_it_empty_but_never_half_filled(): void
    {
        $ca = $this->actor('ca');
        $attributes = $this->patientAttributes();
        unset($attributes['emergency_contact_name'], $attributes['emergency_contact_relationship'], $attributes['emergency_contact_phone']);
        $patient = app(PatientAdministrationService::class)->create($ca, $attributes);
        $this->assertNull($patient->emergency_contact_name);

        $this->expectException(QueryException::class);
        DB::table('patients')->where('id', $patient->id)->update(['emergency_contact_name' => 'Half Filled']);
    }

    public function test_edit_may_add_or_change_but_not_remove_it_and_is_audited_without_values(): void
    {
        $ca = $this->actor('ca');
        $attributes = $this->patientAttributes();
        unset($attributes['emergency_contact_name'], $attributes['emergency_contact_relationship'], $attributes['emergency_contact_phone']);
        $patient = app(PatientAdministrationService::class)->create($ca, $attributes);
        $edit = fn (array $overrides) => $this->actingAs($ca)->patch(route('patients.update', $patient), [
            'full_name' => $patient->full_name, 'date_of_birth' => '1990-01-01', 'sex' => 'female', 'nationality_code' => 'MY',
            'mobile_phone' => $patient->mobile_phone, 'phone_country' => 'MY', 'lock_version' => $patient->fresh()->lock_version,
            ...$overrides,
        ]);

        // A legacy record without one still saves with the three fields blank.
        $edit(['emergency_contact_name' => '', 'emergency_contact_relationship' => '', 'emergency_contact_phone' => ''])->assertSessionHasNoErrors();
        $edit(['emergency_contact_name' => 'Synthetic Spouse', 'emergency_contact_relationship' => '', 'emergency_contact_phone' => ''])
            ->assertSessionHasErrors(['emergency_contact_relationship', 'emergency_contact_phone']);
        $edit(['emergency_contact_name' => 'Synthetic Spouse', 'emergency_contact_relationship' => 'spouse', 'emergency_contact_phone' => '0123456701'])
            ->assertSessionHasNoErrors();
        $this->assertSame('+60123456701', $patient->fresh()->emergency_contact_phone);

        $edit(['emergency_contact_name' => '', 'emergency_contact_relationship' => '', 'emergency_contact_phone' => ''])
            ->assertSessionHasErrors('emergency_contact_name');
        $this->assertSame('Synthetic Spouse', $patient->fresh()->emergency_contact_name);

        $audit = AuditLog::query()->where('event', 'patient.emergency_contact.updated')->sole();
        $this->assertSame(['emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_phone'], $audit->metadata['changed_fields']);
        $this->assertStringNotContainsString('Synthetic Spouse', json_encode($audit->metadata));
    }

    public function test_ec_1_when_registration_settings_make_it_optional_create_patient_may_leave_it_empty_but_never_half_filled(): void
    {
        $ca = $this->actor('ca');
        (new RegistrationSetting)->forceFill(['organisation_id' => $ca->organisation_id, 'require_emergency_contact' => false, 'lock_version' => 1])->save();
        $this->actingAs($ca)->post(route('patients.store'), $this->patientAttributes([
            'emergency_contact_name' => 'Synthetic Half Contact', 'emergency_contact_relationship' => '', 'emergency_contact_phone' => '',
        ]))->assertSessionHasErrors(['emergency_contact_relationship', 'emergency_contact_phone']);
        $this->assertDatabaseCount('patients', 0);

        $this->post(route('patients.store'), $this->patientAttributes([
            'emergency_contact_name' => '', 'emergency_contact_relationship' => '', 'emergency_contact_phone' => '',
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull(Patient::query()->sole()->emergency_contact_name);
    }

    public function test_ec_1_the_setting_defaults_to_required_for_a_clinic_that_never_saved_registration_settings(): void
    {
        $this->assertDatabaseCount('registration_settings', 0);
        $this->actingAs($this->actor('ca'))->post(route('patients.store'), $this->patientAttributes([
            'emergency_contact_name' => '', 'emergency_contact_relationship' => '', 'emergency_contact_phone' => '',
        ]))->assertSessionHasErrors('emergency_contact_name');
    }
}
