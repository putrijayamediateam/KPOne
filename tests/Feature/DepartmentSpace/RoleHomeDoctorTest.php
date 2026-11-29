<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\Identity\Services\ClinicianCredentialService;
use App\Domain\Queue\Display\DoctorRoomService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Clinical\Triage\TriageTestCase;

/**
 * Role homes C (the doctor): the triage zone on the doctor's own waiting rows, "My room today" and "MMC verified". Each reads an existing
 * service under its existing rule; nothing is stored or decided here.
 */
final class RoleHomeDoctorTest extends TriageTestCase
{
    public function test_a_doctors_own_waiting_patient_carries_the_triage_zone_word_and_a_ca_row_carries_none(): void
    {
        $this->approvedGuideline();
        [$ca, $visit] = $this->waitingFixture();
        $this->triage($ca, $visit, ['chosen_zone' => 'green']);
        $doctor = User::query()->findOrFail($visit->assigned_doctor_user_id);
        $this->selectBranch($doctor, $visit->branch);

        $things = collect($this->getJson(route('my-day.next'))->assertOk()->json('things'));
        $consult = $things->firstWhere('kind', 'consult');
        $this->assertNotNull($consult, 'the doctor sees their own waiting patient');
        $this->assertSame(['zone' => 'green', 'triaged' => true], $consult['triage']);
        $this->assertFalse($consult['urgent']);
        $this->assertStringNotContainsString('Waiting', $consult['title'], 'the priority and the wait are chips and detail, not words in the title');
        $this->assertStringNotContainsString('Urgent', $consult['title']);
        $this->assertStringNotContainsString('temperature', json_encode($consult), 'only the zone word leaves, never a reading');

        $this->selectBranch($ca, $visit->branch);
        $call = collect($this->getJson(route('my-day.next'))->assertOk()->json('things'))->firstWhere('kind', 'call');
        $this->assertNotNull($call);
        $this->assertArrayNotHasKey('triage', $call, 'the CA row keeps its original keys');
    }

    public function test_my_room_today_shows_the_doctors_chosen_room_and_is_left_out_for_others(): void
    {
        $doctor = $this->doctor();
        $roomId = (int) DB::table('branch_rooms')->insertGetId(['organisation_id' => $this->organisation->id, 'branch_id' => $this->branch->id, 'kind' => 'consultation',
            'name' => 'Synthetic Room Two', 'sort_order' => 1, 'is_active' => true, 'lock_version' => 1, 'updated_by_user_id' => $doctor->id,
            'created_at' => now(), 'updated_at' => now()]);
        $this->selectBranch($doctor);

        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('room.name', null)->where('room.source', null)->where('room.href', '/queue'));
        app(DoctorRoomService::class)->select($doctor, $roomId, $this->branch->id);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('room.name', 'Synthetic Room Two')->where('room.source', 'chosen'));

        $this->selectBranch($this->actor('ca'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('room', null));
    }

    public function test_mmc_status_is_the_doctors_own_and_never_carries_the_number(): void
    {
        $doctor = $this->doctor();
        $director = $this->actor('director');
        $this->selectBranch($doctor);
        $service = app(ClinicianCredentialService::class);

        $this->assertSame(['set' => false, 'verified' => false, 'href' => '/clinician-credentials/me'], $service->ownStatus($doctor));

        $this->selectBranch($director);
        $service->save($director, $doctor->id, ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'idempotency_key' => (string) Str::uuid(), 'professional_name' => 'Synthetic Doctor', 'mmc_number' => '654321', 'verified' => true]);
        $this->selectBranch($doctor);
        $this->assertSame(['set' => true, 'verified' => true, 'href' => '/clinician-credentials/me'], $service->ownStatus($doctor));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('mmc.verified', true));
        $this->assertStringNotContainsString('654321', $this->get(route('my-day'))->getContent());

        $this->assertNull($service->ownStatus($this->actor('ca')), 'a CA is not a clinician');
    }
}
