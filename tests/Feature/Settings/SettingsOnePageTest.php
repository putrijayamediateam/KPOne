<?php

namespace Tests\Feature\Settings;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Identity\Models\StaffProfile;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\Department;
use App\Domain\Organisation\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\StaffBranchAssignmentBootstrapper;
use Tests\TestCase;

/** Settings (owner, 31 Dec 2026): pages that became one page carry the second part only for people who may open it. */
class SettingsOnePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureReferenceData();
    }

    public function test_registration_settings_carries_the_check_in_links_only_with_their_permission(): void
    {
        $viewer = $this->staff('hr_manager');
        $viewer->givePermissionTo('catalogue.settings.manage.organisation');
        $this->assertFalse($viewer->canAny(['public_checkin_links.manage.branch', 'public_checkin_links.manage.organisation']));
        $this->actingAs($viewer)->get(route('registration-settings.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('checkIn', null));

        $this->actingAs($this->staff('director'))->get(route('registration-settings.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('checkIn.links')->has('checkIn.branches'));
    }

    public function test_payments_carries_the_approval_limits_only_with_their_permission(): void
    {
        $this->actingAs($this->staff('director'))->get(route('payment-methods.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('approvalLimits.approvers')->has('approvalLimits.branch.id'));

        $viewer = $this->staff('hr_manager');
        $viewer->givePermissionTo('payment_methods.manage.organisation');
        $this->assertFalse($viewer->can('billing.approval_limits.manage.organisation'));
        $this->actingAs($viewer)->get(route('payment-methods.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('approvalLimits', null));
    }

    public function test_a_limit_changed_on_payments_returns_there_even_when_it_is_refused(): void
    {
        $director = $this->staff('director');
        $bad = ['expected_branch_id' => Branch::query()->where('code', 'CHERAS')->value('id'), 'user_id' => $director->id, 'capability' => 'panel', 'limit_sen' => 'not a number'];

        $this->actingAs($director)->post(route('billing-approval-limits.store'), [...$bad, 'on_payments' => true])
            ->assertSessionHasErrors()->assertRedirect(route('payment-methods.index'));
        $this->actingAs($director)->post(route('billing-approval-limits.store'), $bad)
            ->assertSessionHasErrors()->assertRedirect(route('billing-approval-limits.index'));
    }

    public function test_audit_logs_lists_only_this_organisations_people_and_activities(): void
    {
        Cache::flush();
        $director = $this->staff('director');
        app(AuditRecorder::class)->record('staff.synthetic_event', $director, [], $director);
        $other = User::factory()->create(['organisation_id' => Organisation::query()->forceCreate(['code' => 'OTHER', 'name' => 'Other'])->id]);

        $this->actingAs($director)->get(route('audit-logs.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('staffOptions', fn ($rows) => collect($rows)->contains('id', $director->id) && ! collect($rows)->contains('id', $other->id))
            ->where('eventCodes', fn ($codes) => collect($codes)->contains('staff.synthetic_event')));
    }

    public function test_the_old_personal_pages_open_my_profile(): void
    {
        $user = $this->staff('ca');

        foreach (['profile.edit', 'security.edit', 'appearance.edit'] as $name) {
            $this->actingAs($user)->get(route($name))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('settings/Profile')->has('passwordRules'));
        }
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create([
            'organisation_id' => Organisation::query()->where('code', 'KLINIK_PUTRIJAYA')->value('id'),
            'name' => 'Synthetic '.Str::random(8),
        ]);
        $profile = StaffProfile::query()->forceCreate([
            'user_id' => $user->id,
            'department_id' => Department::query()->where('code', 'CLINICAL')->value('id'),
            'staff_number' => 'SYN-'.Str::upper(Str::random(8)),
            'job_title' => 'Synthetic Test Role',
        ]);
        StaffBranchAssignmentBootstrapper::create($profile, Branch::query()->where('code', 'CHERAS')->firstOrFail(), [
            'assignment_type' => 'permanent',
            'is_primary' => true,
            'valid_from' => now()->toDateString(),
        ]);
        $user->assignRole($role);

        return $user->refresh();
    }
}
