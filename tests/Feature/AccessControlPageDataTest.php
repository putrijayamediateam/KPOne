<?php

namespace Tests\Feature;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\Identity\Models\StaffProfile;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\Department;
use App\Domain\Organisation\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CL3: the Access control page also receives per-role people counts and the declared authority set. Synthetic data. */
class AccessControlPageDataTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role, bool $active = true): User
    {
        $organisation = Organisation::query()->where('code', 'KLINIK_PUTRIJAYA')->firstOrFail();
        $user = User::factory()->create(['organisation_id' => $organisation->id, 'is_active' => $active, 'email' => 'cl3.'.uniqid().'@kpone.test']);
        StaffProfile::query()->forceCreate([
            'user_id' => $user->id,
            'department_id' => Department::query()->where('organisation_id', $organisation->id)->firstOrFail()->id,
            'job_title' => 'Dummy Position',
        ]);
        $user->assignRole($role);

        return $user->refresh();
    }

    public function test_page_receives_people_counts_and_authority_permissions(): void
    {
        $this->ensureReferenceData();
        Branch::query()->firstOrFail();
        $director = $this->staff('director');
        $this->staff('ca');
        $this->staff('ca');
        $this->staff('ca', false);

        $this->actingAs($director)->get(route('access-control.index'))->assertOk()->assertInertia(
            fn (Assert $page) => $page
                ->component('AccessControl/Index')
                ->where('authorityPermissions', PermissionCatalogue::AUTHORITY_OVER_PEOPLE_AND_ACCESS)
                ->where('roles', fn ($roles) => collect($roles)->every(fn ($role) => array_keys($role) === ['id', 'name', 'permissions']))
                ->where('peopleByRole', function ($counts) {
                    $roleId = fn (string $name) => Role::query()->where('name', $name)->value('id');
                    $counts = collect($counts);

                    return $counts[$roleId('ca')] === 2
                        && $counts[$roleId('director')] === 1
                        && $counts[$roleId('hr_manager')] === 0;
                }),
        );
    }
}
