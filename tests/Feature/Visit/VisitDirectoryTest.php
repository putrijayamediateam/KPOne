<?php

namespace Tests\Feature\Visit;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Assignment\DoctorAssignmentService;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitReasonService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VisitDirectoryTest extends VisitTestCase
{
    public function test_registration_create_shows_bounded_branch_relevant_recent_patients_with_minimized_projection(): void
    {
        $ca = $this->actor();
        $director = $this->actor('director');
        $branchRelevant = $this->patient($director, [
            'full_name' => 'Synthetic Branch Recent',
            'mobile_phone' => '0123456789',
            'identifiers' => [['identifier_type' => 'nric', 'value' => '900101011234']],
        ]);
        foreach (range(1, 21) as $index) {
            $this->patient($director, ['full_name' => 'Synthetic Recent '.str_pad((string) $index, 2, '0', STR_PAD_LEFT)]);
        }
        $this->register($ca, $branchRelevant);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->actingAs($ca)->get(route('registration.create'));
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $response->assertOk()
            ->assertHeaderContains('Cache-Control', 'private')
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn ($page) => $page
                ->component('Registration/Create')
                ->has('recentPatients', 20)
                ->where('recentPatients.0.patientNumber', $branchRelevant->patient_number)
                ->where('recentPatients.0.fullName', 'Synthetic Branch Recent')
                ->has('recentPatients.0.identifier.maskedValue')
                ->has('recentPatients.0.maskedPhone')
                ->missing('recentPatients.0.id')
                ->missing('recentPatients.0.organisationId')
                ->missing('recentPatients.0.mobilePhone')
                ->missing('recentPatients.0.email')
                ->missing('recentPatients.0.address')
                ->missing('recentPatients.0.normalizedValue'));
        $response->assertDontSee('900101011234')->assertDontSee('0123456789');
        $this->assertSame(1, $queries->filter(fn (string $query): bool => str_contains($query, 'from "branches"')
            && str_contains($query, 'order by "name" asc'))->count(), 'Branch list should be resolved once per request.');
        $assignmentQueries = $queries->filter(fn (string $query): bool => str_starts_with(
            $query,
            'select "id", "branch_id", "valid_from", "valid_until" from "staff_branch_assignments"',
        ));
        $this->assertSame(1, $assignmentQueries->count(), 'Branch assignments should be loaded once per request.');
        $this->assertSame(1, $queries->filter(fn (string $query): bool => preg_match('/^select .* from "patient_identifiers"/', $query) === 1)->count(), 'Recent Patient identifiers should be eager loaded once.');
    }

    public function test_registration_create_defers_the_backdrop_board_without_other_branch_counts_or_qr_intakes(): void
    {
        $ca = $this->actor();
        $this->register($ca, $this->patient($this->actor('director'), ['full_name' => 'Synthetic Backdrop Row']));

        $this->actingAs($ca)->get(route('registration.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Registration/Create')
                ->missing('board')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('board.visits.data', 1)
                    ->where('board.visits.data.0.patientName', 'Synthetic Backdrop Row')
                    ->has('board.options.branch')
                    ->where('board.branchesToday', null)
                    ->where('board.qrIntakes', null)));
    }

    public function test_registration_create_from_a_patient_profile_defers_that_profile_instead_of_the_board(): void
    {
        // Page review (owner, 4 Dec 2026): opened from the profile, the popup sits over that profile.
        $ca = $this->actor();
        $patient = $this->patient($this->actor('director'), ['full_name' => 'Synthetic Profile Backdrop']);

        $this->actingAs($ca)->get(route('registration.create', ['from' => 'patient', 'patient' => $patient->patient_number]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Registration/Create')
                ->where('board', null)
                ->missing('profile')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->where('profile.patient.patientNumber', $patient->patient_number)
                    ->where('profile.patient.identity.fullName', 'Synthetic Profile Backdrop')
                    ->where('profile.history', null)));

        // An unknown number draws no profile; the popup still opens.
        $this->actingAs($ca)->get(route('registration.create', ['from' => 'patient', 'patient' => 'KP-99999999']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload->where('profile', null)));
    }

    public function test_edit_patient_defers_the_patient_profile_behind_the_popup(): void
    {
        // Page review (owner, 4 Dec 2026): Edit patient sits over the blurred profile, as in the demo.
        $ca = $this->actor();
        $patient = $this->patient($this->actor('director'), ['full_name' => 'Synthetic Edit Backdrop']);

        $this->actingAs($ca)->get(route('patients.edit', $patient))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Patient/Edit')
                ->missing('profile')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->where('profile.patient.patientNumber', $patient->patient_number)
                    ->where('profile.patient.identity.fullName', 'Synthetic Edit Backdrop')
                    ->where('profile.history', null)));
    }

    public function test_create_patient_from_register_visit_defers_the_same_backdrop_board_and_plain_create_has_none(): void
    {
        $ca = $this->actor();
        $this->register($ca, $this->patient($this->actor('director'), ['full_name' => 'Synthetic Backdrop Row']));

        $this->actingAs($ca)->get(route('patients.create', ['then' => 'register']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Patient/Create')
                ->missing('board')
                ->loadDeferredProps(fn ($reload) => $reload
                    ->where('board.visits.data.0.patientName', 'Synthetic Backdrop Row')
                    ->where('board.qrIntakes', null)));
        $this->actingAs($ca)->get(route('patients.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Patient/Create')->where('board', null));
    }

    public function test_recent_patients_are_not_available_to_roles_without_registration_authority(): void
    {
        foreach (['technical_admin', 'resident_doctor'] as $role) {
            $this->actingAs($this->actor($role))
                ->get(route('registration.create'))
                ->assertForbidden()
                ->assertDontSee('recentPatients');
        }
    }

    public function test_register_visit_doctor_cards_say_who_is_free_and_how_many_wait_with_auto_off(): void
    {
        // Page review (owner, 6 Dec 2026): with Auto off each doctor still carries free, waiting and room; never sales.
        $ca = $this->actor();
        $busy = $this->actor('resident_doctor');
        $free = $this->actor('resident_doctor');
        $patient = $this->patient();
        $this->selectBranch($ca);
        $reason = app(VisitReasonService::class)->create($ca, 'Synthetic fever');
        $this->post(route('registration.store'), $this->visitAttributes($patient, [
            'visit_type' => 'consultation',
            'assigned_doctor_user_id' => $busy->id,
            'visit_reason_public_ids' => [$reason->public_id],
        ]))->assertRedirect(route('registration.index'));

        $doctors = collect($this->actingAs($ca)->get(route('registration.create'))->assertOk()
            ->viewData('page')['props']['options']['doctors'])->keyBy('id');

        $this->assertFalse($this->app->make(DoctorAssignmentService::class)->isAvailable($this->branch, CarbonImmutable::now()));
        $this->assertSame(['id', 'name', 'waiting', 'room', 'free'], array_keys($doctors[$busy->id]));
        $this->assertSame(1, $doctors[$busy->id]['waiting']);
        $this->assertFalse($doctors[$busy->id]['free']);
        $this->assertSame(0, $doctors[$free->id]['waiting']);
        $this->assertSame($doctors[$free->id]['room'], $doctors[$free->id]['free']);
    }

    public function test_search_results_carry_the_last_visit_at_the_active_branch_only(): void
    {
        // Page review (owner, 6 Dec 2026): "Last visit" beside each result, from the active branch's visits only.
        $ca = $this->actor();
        $seen = $this->patient(null, ['full_name' => 'Synthetic Last Visit Seen']);
        $this->patient(null, ['full_name' => 'Synthetic Last Visit Never']);
        $visit = $this->register($ca, $seen);

        $this->actingAs($ca)->postJson(route('patients.search'), ['query' => 'Synthetic Last Visit', 'search_type' => 'name'])
            ->assertOk()
            ->assertJsonPath('data.0.fullName', 'Synthetic Last Visit Never')
            ->assertJsonPath('data.0.lastVisitAt', null)
            ->assertJsonPath('data.1.fullName', 'Synthetic Last Visit Seen')
            ->assertJsonPath('data.1.lastVisitAt', $visit->registered_at->utc()->toIso8601String());

        $other = Branch::query()->where('organisation_id', $this->branch->organisation_id)
            ->whereKeyNot($this->branch->id)->firstOrFail();
        $elsewhere = $this->actor('ca', $other);
        $this->selectBranch($elsewhere, $other);
        $this->postJson(route('patients.search'), ['query' => 'Synthetic Last Visit Seen', 'search_type' => 'name'])
            ->assertOk()
            ->assertJsonPath('data.0.lastVisitAt', null);
    }

    public function test_register_visit_shows_the_chosen_patients_previous_visits_at_the_active_branch_only(): void
    {
        // Page review (owner, 7 Dec 2026, layout B): previous visits beside the form, with reason and doctor, no money.
        $ca = $this->actor();
        $doctor = $this->actor('resident_doctor');
        $patient = $this->patient();
        $consultation = $this->register($ca, $patient, [
            'visit_type' => 'consultation',
            'assigned_doctor_user_id' => $doctor->id,
            'visit_reason' => 'Synthetic previous fever',
        ]);
        $otc = $this->register($ca, $patient, ['confirm_repeat' => true]);

        $this->actingAs($ca)->getJson(route('registration.previous-visits', ['patient_number' => $patient->patient_number]))
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertExactJsonStructure(['count', 'visits' => ['*' => ['visitNumber', 'registeredAt', 'visitType', 'status', 'coverage', 'reason', 'doctor']]])
            ->assertJsonPath('count', 2)
            ->assertJsonPath('visits.0.visitNumber', $otc->visit_number)
            ->assertJsonPath('visits.0.doctor', null)
            ->assertJsonPath('visits.1.visitNumber', $consultation->visit_number)
            ->assertJsonPath('visits.1.reason', 'Synthetic previous fever')
            ->assertJsonPath('visits.1.doctor', $doctor->name)
            ->assertJsonPath('visits.1.coverage', 'self_pay');

        $this->getJson(route('registration.previous-visits', ['patient_number' => 'KP-99999999']))->assertNotFound();

        $other = Branch::query()->where('organisation_id', $this->branch->organisation_id)
            ->whereKeyNot($this->branch->id)->firstOrFail();
        $elsewhere = $this->actor('ca', $other);
        $this->selectBranch($elsewhere, $other);
        $this->getJson(route('registration.previous-visits', ['patient_number' => $patient->patient_number]))
            ->assertOk()
            ->assertExactJson(['count' => 0, 'visits' => []]);

        $this->actingAs($this->actor('hr_manager'))
            ->getJson(route('registration.previous-visits', ['patient_number' => $patient->patient_number]))
            ->assertForbidden();
    }

    public function test_visit_details_layout_b_carries_the_link_flags_and_why_the_patient_left_the_queue(): void
    {
        // Page review (owner, 7 Dec 2026, layout B): yes/no link flags and the queue removal reason; no clinical content.
        $ca = $this->actor();
        $doctor = $this->actor('resident_doctor');
        $patient = $this->patient();
        $this->selectBranch($ca);
        $reason = app(VisitReasonService::class)->create($ca, 'Synthetic layout B reason');
        $this->post(route('registration.store'), $this->visitAttributes($patient, [
            'visit_type' => 'consultation',
            'assigned_doctor_user_id' => $doctor->id,
            'visit_reason_public_ids' => [$reason->public_id],
        ]))->assertRedirect(route('registration.index'));
        $visit = Visit::query()->where('patient_id', $patient->id)->latest('id')->firstOrFail();

        $props = $this->get(route('visits.show', $visit))->assertOk()->viewData('page')['props']['visit'];
        $this->assertTrue($props['can']['viewPatient']);
        $this->assertSame($ca->can('visits.history.view.branch'), $props['can']['history']);
        $this->assertFalse($props['can']['openBilling']);
        $this->assertSame('waiting', $props['queue']['status']);
        $this->assertArrayHasKey('removalReason', $props['queue']);
        $this->assertNull($props['queue']['removalReason']);

        $visit->queueEntry->forceFill(['status' => 'removed', 'removed_at' => now(), 'removal_reason' => 'sent_to_billing'])->save();
        // Sent to billing: the CA (who holds billing.view.branch) now gets the Billing link.
        $props = $this->get(route('visits.show', $visit))->assertOk()->viewData('page')['props']['visit'];
        $this->assertSame('sent_to_billing', $props['queue']['removalReason']);
        $this->assertTrue($props['can']['openBilling']);
    }

    public function test_patient_search_remains_organisation_wide_from_registration(): void
    {
        $ca = $this->actor();
        $patient = $this->patient($this->actor('director'), ['full_name' => 'Synthetic Organisation Search']);

        $this->actingAs($ca)->postJson(route('patients.search'), [
            'query' => 'Organisation Search',
            'search_type' => 'name',
        ])->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.patientNumber', $patient->patient_number);
    }

    public function test_registration_filters_are_applied_server_side(): void
    {
        $ca = $this->actor();
        $normal = $this->register($ca, $this->patient(), ['priority' => 'normal']);
        $urgent = $this->register($ca, $this->patient(), ['priority' => 'urgent']);

        $this->actingAs($ca)->postJson(route('registration.search'), ['priority' => 'urgent'])
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.visitNumber', $urgent->visit_number)
            ->assertJsonMissing(['visitNumber' => $normal->visit_number]);
    }

    public function test_consultation_validation_uses_clinic_facing_language(): void
    {
        $ca = $this->actor();
        $patient = $this->patient();
        $this->selectBranch($ca);

        $this->post(route('registration.store'), [
            ...$this->visitAttributes($patient),
            'idempotency_key' => (string) Str::uuid(),
            'visit_type' => 'consultation',
            'assigned_doctor_user_id' => null,
            'visit_reason' => null,
        ])->assertSessionHasErrors([
            'assigned_doctor_user_id' => 'Please select a doctor for this consultation.',
            'visit_reason_public_ids' => 'Select at least one Visit Reason.',
        ]);
    }

    public function test_console_is_branch_day_scoped_paginated_and_minimized(): void
    {
        $ca = $this->actor();
        $visit = $this->register($ca, $this->patient(), ['visit_reason' => 'Synthetic bounded administrative reason']);

        $this->actingAs($ca)->get(route('registration.index'))
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'private')
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn ($page) => $page
                ->component('Registration/Index')
                ->where('options.branch.timezone', $this->branch->timezone)
                ->missing('options.idempotencyKey')
                ->missing('options.panels')
                ->where('visits.total', 1)
                ->where('visits.data.0.visitNumber', $visit->visit_number)
                ->missing('visits.data.0.id')
                ->missing('visits.data.0.memberReference')
                ->missing('visits.data.0.phone')
                ->missing('visits.data.0.email'));
    }

    public function test_search_row_carries_its_own_branch_local_registration_date(): void
    {
        try {
            Date::setTestNow('2026-09-20 03:00:00 UTC');
            $ca = $this->actor();
            $earlier = $this->register($ca, $this->patient());

            Date::setTestNow('2026-09-22 03:00:00 UTC');
            $later = $this->register($ca, $this->patient());

            $response = $this->actingAs($ca)->postJson(route('registration.search'), [
                'date_from' => '2026-09-20',
                'date_to' => '2026-09-22',
            ])->assertOk()->assertJsonPath('total', 2);

            $rows = collect($response->json('data'))->keyBy('visitNumber');
            $this->assertSame('2026-09-20', $rows[$earlier->visit_number]['registeredAtDate']);
            $this->assertSame('2026-09-22', $rows[$later->visit_number]['registeredAtDate']);
            $this->assertNotSame(
                $rows[$earlier->visit_number]['registeredAtDate'],
                $rows[$later->visit_number]['registeredAtDate'],
                'Two visits registered on different branch-local days must not share one date.',
            );
        } finally {
            Date::setTestNow();
        }
    }

    public function test_todays_board_keeps_an_open_visit_from_an_earlier_day_as_carry_over(): void
    {
        try {
            Date::setTestNow('2026-09-20 03:00:00 UTC');
            $ca = $this->actor();
            $open = $this->register($ca, $this->patient());
            $finished = $this->register($ca, $this->patient());
            $finished->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $ca->id, 'cancellation_reason' => 'Registered twice'])->save();

            Date::setTestNow('2026-09-22 03:00:00 UTC');
            $today = $this->register($ca, $this->patient());

            $rows = collect($this->actingAs($ca)->postJson(route('registration.search'), [])
                ->assertOk()->assertJsonPath('total', 2)->json('data'))->keyBy('visitNumber');
            $this->assertTrue($rows[$open->visit_number]['carryOver']);
            $this->assertFalse($rows[$today->visit_number]['carryOver']);
            $this->assertArrayNotHasKey($finished->visit_number, $rows->all());

            // A chosen date shows that day only, as before.
            $this->actingAs($ca)->postJson(route('registration.search'), ['date_from' => '2026-09-22', 'date_to' => '2026-09-22'])
                ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.visitNumber', $today->visit_number);

            // The board itself sends today's date and carry_over with every search: Carry-over stays when you change tab.
            $this->actingAs($ca)->postJson(route('registration.search'), ['date_from' => '2026-09-22', 'date_to' => '2026-09-22', 'board_status' => 'billing', 'carry_over' => true])
                ->assertOk()->assertJsonPath('total', 0);
            $this->actingAs($ca)->postJson(route('registration.search'), ['date_from' => '2026-09-22', 'date_to' => '2026-09-22', 'board_status' => 'all', 'carry_over' => true])
                ->assertOk()->assertJsonPath('total', 2);
        } finally {
            Date::setTestNow();
        }
    }

    public function test_server_filters_escape_like_metacharacters_and_accept_exact_patient_number(): void
    {
        $ca = $this->actor();
        $patient = $this->patient();
        $this->register($ca, $patient);

        foreach (['%%%', '___'] as $query) {
            $this->actingAs($ca)->postJson(route('registration.search'), ['patient_query' => $query])
                ->assertOk()->assertJsonPath('total', 0);
        }
        $this->actingAs($ca)->postJson(route('registration.search'), ['patient_query' => $patient->patient_number])
            ->assertOk()->assertJsonPath('total', 1);
    }

    public function test_console_rejects_more_than_31_days(): void
    {
        $ca = $this->actor();
        $this->actingAs($ca)->postJson(route('registration.search'), [
            'date_from' => '2026-01-01',
            'date_to' => '2026-02-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('date_to');
    }

    public function test_console_accepts_a_full_31_day_month(): void
    {
        $ca = $this->actor();
        $this->actingAs($ca)->postJson(route('registration.search'), [
            'date_from' => '2026-01-01',
            'date_to' => '2026-01-31',
        ])->assertOk();
    }

    public function test_malaysia_midnight_defines_operational_day(): void
    {
        try {
            Date::setTestNow('2026-08-27 15:59:00 UTC');
            $ca = $this->actor();
            $patient = $this->patient();
            $beforeMidnight = $this->register($ca, $patient);

            Date::setTestNow('2026-08-27 16:01:00 UTC');
            $afterMidnight = $this->register($ca, $patient);

            $this->assertSame('2026-08-27', $beforeMidnight->registered_at->setTimezone('Asia/Kuala_Lumpur')->toDateString());
            $this->assertSame('2026-08-28', $afterMidnight->registered_at->setTimezone('Asia/Kuala_Lumpur')->toDateString());
            $this->assertDatabaseCount('visits', 2);
            $this->actingAs($ca)->postJson(route('registration.search'), [
                'date_from' => '2026-08-27',
                'date_to' => '2026-08-27',
            ])->assertOk()->assertJsonPath('total', 1);
            $this->actingAs($ca)->postJson(route('registration.search'), [
                'date_from' => '2026-08-28',
                'date_to' => '2026-08-28',
            ])->assertOk()->assertJsonPath('total', 1);
        } finally {
            Date::setTestNow();
        }
    }
}
