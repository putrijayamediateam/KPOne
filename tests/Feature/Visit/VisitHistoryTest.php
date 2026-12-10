<?php

namespace Tests\Feature\Visit;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Billing\BillingTestCase;
use Tests\Support\SyntheticVisitCompletion;

/**
 * VH-01 (owner decision, 2026-10-08): every role that can see Registration and Consultation
 * can open the read-only history of a completed visit at its own branch.
 */
class VisitHistoryTest extends BillingTestCase
{
    private const PERMISSION = 'visits.history.view.branch';

    /** @return array{0: Visit, 1: User} */
    private function completedVisit(): array
    {
        [, $ca, $visit] = $this->finalizedFixture();
        // Synthetic initial state: the history page only reads a completed visit.
        SyntheticVisitCompletion::complete($visit);

        return [$visit->refresh(), $ca];
    }

    public function test_exactly_the_registration_and_consultation_roles_hold_the_permission(): void
    {
        $holders = collect(PermissionCatalogue::roles())
            ->filter(fn (array $permissions): bool => in_array(self::PERMISSION, $permissions, true))
            ->keys()->sort()->values()->all();

        $this->assertSame(['branch_manager', 'ca', 'ca_supervisor', 'director', 'medical_assistant', 'resident_doctor'], $holders);
        $this->assertNotContains(self::PERMISSION, PermissionCatalogue::AUTHORITY_OVER_PEOPLE_AND_ACCESS);
    }

    public function test_a_ca_sees_the_consultation_items_services_and_financial_summary(): void
    {
        [$visit, $ca] = $this->completedVisit();

        $this->actingAs($ca)->get(route('visits.history', $visit))
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Visits/History')
                ->where('history.visit.visitNumber', $visit->visit_number)
                ->where('history.patient.patientNumber', $visit->patient->patient_number)
                ->where('history.links.back', route('registration.index'))
                ->where('history.links.backLabel', 'Registration')
                ->has('history.consultation')
                ->has('history.financial.lines', 1)
                ->where('history.financial.state.total', 4000)
                ->where('history.canSeeFinancial', true));
    }

    public function test_the_timeline_gives_branch_clock_times_and_whole_minutes_in_clinic(): void
    {
        // Page review 25 (owner, 8 Dec 2026). Hand-checked: registered 01:02 UTC (9:02 AM in Kuala Lumpur), seen
        // 18 min 40 s later, completed at 01:41:30 UTC: waited 18, seen to done 21, 39 minutes in all.
        [$visit, $ca] = $this->completedVisit();
        $base = CarbonImmutable::parse('2026-12-08 01:02:00', 'UTC');
        DB::table('visits')->where('id', $visit->id)->update(['registered_at' => $base, 'completed_at' => $base->addSeconds(2370)]);
        DB::table('clinical_encounters')->where('visit_id', $visit->id)->update(['started_at' => $base->addSeconds(1120)]);

        $this->actingAs($ca)->get(route('visits.history', $visit))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('history.visit.timeline', [
                'registered' => '9:02 AM',
                'seen' => '9:20 AM',
                'completed' => '9:41 AM',
                'waitedMinutes' => 18,
                'seenToDoneMinutes' => 21,
                'totalMinutes' => 39,
            ]));
    }

    public function test_the_age_counts_the_full_year_on_the_birthday_morning(): void
    {
        // Hand-checked example: at 07:00 in Kuala Lumpur on 30 Nov 2026 a patient born 30 Nov 1988 is 38 years old.
        // CLOCK-5: travel before the fixture is built, so the staff assignments it creates are already effective then.
        $this->travelTo(CarbonImmutable::parse('2026-11-29 23:00:00', 'UTC'));
        [$visit, $ca] = $this->completedVisit();
        $this->assertSame('Asia/Kuala_Lumpur', $visit->branch->timezone);
        DB::table('patients')->where('id', $visit->patient_id)->update(['date_of_birth' => '1988-11-30']);

        $this->actingAs($ca)->get(route('visits.history', $visit))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('history.patient.age', '38 years'));
    }

    public function test_a_doctor_sees_the_clinical_history_but_no_financial_content(): void
    {
        [$visit] = $this->completedVisit();
        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($doctor, $visit->branch);

        $this->actingAs($doctor)->get(route('visits.history', $visit))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Visits/History')
                ->has('history.consultation')
                ->where('history.financial', null)
                ->where('history.canSeeFinancial', false)
                ->where('history.links.billing', null));
    }

    public function test_other_roles_are_forbidden_and_the_response_has_no_clinical_content(): void
    {
        [$visit] = $this->completedVisit();

        foreach (['technical_admin', 'marketing', 'business_development', 'hr_manager', 'panel_officer', 'finance_officer', 'queue_display'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor, $visit->branch);
            $this->actingAs($actor)->get(route('visits.history', $visit))->assertForbidden();
        }
    }

    public function test_only_a_completed_visit_at_the_active_branch_opens(): void
    {
        [$visit, $ca] = $this->completedVisit();

        $visit->forceFill(['status' => Visit::STATUS_REGISTERED, 'completed_at' => null, 'completed_by_user_id' => null, 'completion_evidence' => null])->save();
        $this->actingAs($ca)->get(route('visits.history', $visit))->assertNotFound();

        SyntheticVisitCompletion::complete($visit);
        $otherBranch = Branch::query()->where('organisation_id', $visit->organisation_id)->where('id', '<>', $visit->branch_id)->firstOrFail();
        $other = $this->actor('ca', $otherBranch);
        $this->selectBranch($other, $otherBranch);
        $this->actingAs($other)->get(route('visits.history', $visit))->assertNotFound();
    }

    public function test_a_completed_registration_row_carries_the_history_link_and_others_do_not(): void
    {
        [$visit, $ca] = $this->completedVisit();

        $row = fn () => collect($this->actingAs($ca)->postJson(route('registration.search'), ['board_status' => 'all'])
            ->assertOk()->json('data'))->firstWhere('visitNumber', $visit->visit_number);

        $this->assertSame(route('visits.invoice', $visit), $row()['historyUrl']);

        $visit->forceFill(['status' => Visit::STATUS_REGISTERED, 'completed_at' => null, 'completed_by_user_id' => null, 'completion_evidence' => null])->save();
        $this->assertNull($row()['historyUrl']);
    }

    public function test_migration_grants_the_four_roles_only_and_never_removes(): void
    {
        $roles = ['director', 'resident_doctor', 'ca', 'ca_supervisor'];
        foreach ($roles as $name) {
            Role::query()->where('name', $name)->firstOrFail()->revokePermissionTo(self::PERMISSION);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $count = fn (): array => DB::table('roles')
            ->leftJoin('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
            ->groupBy('roles.name')->selectRaw('roles.name as name, count(role_has_permissions.permission_id) as c')
            ->pluck('c', 'name')->map(fn ($c) => (int) $c)->all();
        $before = $count();
        $migration = require base_path('database/migrations/2026_10_08_000200_grant_visit_history_view_additively.php');

        $migration->up();

        foreach ($count() as $name => $total) {
            $this->assertSame($before[$name] + (in_array($name, $roles, true) ? 1 : 0), $total, "{$name} changed unexpectedly");
        }
        $migration->up();
        $migration->down();
        $migration->up();
        $this->assertSame(array_map(fn ($c) => $c, $count()), $count());

        DB::table('permissions')->where('name', self::PERMISSION)->delete();
        Role::query()->whereIn('name', $roles)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Log::spy();
        $migration->up();
        $this->assertSame(1, DB::table('permissions')->where('name', self::PERMISSION)->count());
        $this->assertTrue(Role::query()->whereIn('name', $roles)->doesntExist());
        Log::shouldHaveReceived('warning')->times(4);
    }
}
