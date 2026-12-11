<?php

namespace Tests\Feature\Patient;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Patient\Models\Patient;
use App\Domain\Patient\Services\PatientAdministrationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Page review (owner, 4 Dec 2026): name, relation and phone, all three or none; optional on Create patient (owner, 10 Dec 2026). */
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

    public function test_create_patient_allows_no_emergency_contact_but_never_half_of_one(): void
    {
        $ca = $this->actor('ca');
        $this->actingAs($ca)->post(route('patients.store'), $this->patientAttributes([
            'emergency_contact_name' => 'Synthetic Spouse', 'emergency_contact_relationship' => '', 'emergency_contact_phone' => '',
        ]))->assertSessionHasErrors(['emergency_contact_relationship', 'emergency_contact_phone']);
        $this->post(route('patients.store'), $this->patientAttributes(['emergency_contact_relationship' => 'neighbour']))
            ->assertSessionHasErrors('emergency_contact_relationship');
        $this->post(route('patients.store'), $this->patientAttributes(['emergency_contact_phone' => '12']))
            ->assertSessionHasErrors('emergency_contact_phone');
        $this->assertDatabaseCount('patients', 0);

        $this->post(route('patients.store'), $this->patientAttributes([
            'emergency_contact_name' => '', 'emergency_contact_relationship' => '', 'emergency_contact_phone' => '',
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $without = $this->patientAttributes();
        unset($without['emergency_contact_name'], $without['emergency_contact_relationship'], $without['emergency_contact_phone']);
        $this->post(route('patients.store'), $without)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(2, Patient::query()->whereNull('emergency_contact_name')->whereNull('emergency_contact_phone')->count());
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
}
