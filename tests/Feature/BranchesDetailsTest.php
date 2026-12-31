<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\StaffProfile;
use App\Domain\Organisation\BusinessDetails\BranchBusinessProfile;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\Department;
use App\Domain\Organisation\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\StaffBranchAssignmentBootstrapper;
use Tests\TestCase;

/** Stage 3: the read-only detail the Branches page shows beside each branch (rooms, staff counts, contact, readiness, links). */
class BranchesDetailsTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $organisation;

    private Branch $cheras;

    private Branch $puchong;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureReferenceData();
        $this->organisation = Organisation::query()->where('code', 'KLINIK_PUTRIJAYA')->firstOrFail();
        $this->cheras = Branch::query()->where('code', 'CHERAS')->firstOrFail();
        $this->puchong = Branch::query()->where('code', 'PUCHONG')->firstOrFail();
    }

    public function test_a_director_gets_rooms_staff_counts_contact_readiness_and_links_for_every_listed_branch(): void
    {
        $director = $this->staff('director', [$this->cheras]);
        $this->staff('ca', [$this->cheras]);
        $this->staff('ca', [$this->cheras]);
        $this->staff('ca', [$this->puchong]);
        $this->room($this->cheras, 'Room 1', 'consultation', 1);
        $this->room($this->cheras, 'Hidden room', 'consultation', 2, false);
        BranchBusinessProfile::query()->forceCreate([
            'organisation_id' => $this->organisation->id, 'branch_id' => $this->cheras->id, 'clinic_name' => 'Klinik Test Cheras',
            'address_line_1' => '1 Test Street', 'postcode' => '56000', 'city' => 'Cheras', 'state' => 'Kuala Lumpur', 'country' => 'Malaysia',
            'phone' => '+60312345678', 'email' => 'cheras@kpone.test', 'lock_version' => 1,
        ]);

        $this->actingAs($director)->get(route('branches.index'))->assertOk()->assertInertia(function (Assert $page) {
            $page->component('Branches/Index')
                ->where('links.businessDetails', true)->where('links.report', true)
                ->has('details.'.$this->cheras->id, fn (Assert $d) => $d
                    ->where('rooms', [['id' => DB::table('branch_rooms')->where('name', 'Room 1')->value('id'), 'name' => 'Room 1', 'kind' => 'consultation']])
                    ->where('staffCounts', fn ($rows) => collect($rows)->firstWhere('role', 'ca')['count'] === 2
                        && collect($rows)->firstWhere('role', 'director')['count'] === 1)
                    ->where('contact.address', '1 Test Street, 56000 Cheras, Kuala Lumpur')
                    ->where('contact.phone', '+60312345678')->where('contact.email', 'cheras@kpone.test')
                    ->where('readiness.status', 'needs_footer')->where('readiness.hasFooter', false)
                    ->etc())
                ->has('details.'.$this->puchong->id, fn (Assert $d) => $d
                    ->where('rooms', [])
                    ->where('staffCounts', fn ($rows) => collect($rows)->firstWhere('role', 'ca')['count'] === 1)
                    ->where('contact.address', null)
                    ->where('readiness.status', 'letters_blocked')
                    ->etc());
        });
    }

    public function test_a_branch_scoped_ca_only_gets_details_for_their_own_branch_and_no_business_details(): void
    {
        $ca = $this->staff('ca', [$this->cheras]);
        $this->staff('ca', [$this->puchong]);
        $this->room($this->puchong, 'Other branch room', 'consultation', 1);

        $this->actingAs($ca)->get(route('branches.index'))->assertOk()->assertInertia(function (Assert $page) {
            $page->has('branches', 1)
                ->where('links.businessDetails', false)
                ->has('details', 1)
                ->has('details.'.$this->cheras->id, fn (Assert $d) => $d
                    ->where('contact', null)->where('readiness', null)->etc());
        });
    }

    /** Settings page 2 (owner, 31 Dec 2026): Business details carries the same cards; the company is for its viewers only. */
    public function test_business_details_carries_the_branch_cards_and_the_company_stays_with_its_viewers(): void
    {
        $director = $this->staff('director', [$this->cheras]);
        BranchBusinessProfile::query()->forceCreate([
            'organisation_id' => $this->organisation->id, 'branch_id' => $this->puchong->id, 'clinic_name' => 'Klinik Test Puchong',
            'address_line_1' => '2 Test Street', 'postcode' => '47100', 'city' => 'Puchong', 'state' => 'Selangor', 'country' => 'Malaysia',
            'phone' => '+60312345678', 'phone_secondary' => '+60312345679', 'lock_version' => 1,
        ]);

        $this->actingAs($director)->get(route('business-details.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('directory.branches', 3)
            ->where('directory.company.name', $this->organisation->name)->where('directory.company.logoUrl', null)
            ->where('directory.details.'.$this->puchong->id.'.contact.clinicName', 'Klinik Test Puchong')
            ->where('directory.details.'.$this->puchong->id.'.contact.phoneSecondary', '+60312345679')
            ->where('directory.details.'.$this->puchong->id.'.contact.footer', null));

        $this->actingAs($this->staff('ca', [$this->cheras]))->get(route('branches.index'))->assertInertia(fn (Assert $page) => $page
            ->where('company', null));
    }

    public function test_staff_counts_ignore_ended_future_and_inactive_assignments(): void
    {
        $director = $this->staff('director', [$this->cheras]);
        $ended = $this->staff('ca', [$this->cheras]);
        DB::table('staff_branch_assignments')->where('staff_profile_id', $ended->staffProfile->id)->update(['valid_until' => now()->subDay()->toDateString()]);
        $future = $this->staff('ca', [$this->cheras]);
        DB::table('staff_branch_assignments')->where('staff_profile_id', $future->staffProfile->id)->update(['valid_from' => now()->addDays(3)->toDateString()]);
        $inactive = $this->staff('ca', [$this->cheras]);
        $inactive->forceFill(['is_active' => false])->save();

        $this->actingAs($director)->get(route('branches.index'))->assertInertia(fn (Assert $page) => $page
            ->where('details.'.$this->cheras->id.'.staffCounts', fn ($rows) => collect($rows)->firstWhere('role', 'ca') === null));
    }

    public function test_no_names_or_emails_of_staff_reach_the_page(): void
    {
        $director = $this->staff('director', [$this->cheras]);
        $ca = $this->staff('ca', [$this->cheras]);

        $body = $this->actingAs($director)->get(route('branches.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString($ca->email, (string) $body);
        $this->assertStringNotContainsString($ca->name, (string) $body);
    }

    private function room(Branch $branch, string $name, string $kind, int $order, bool $active = true): void
    {
        DB::table('branch_rooms')->insert(['organisation_id' => $this->organisation->id, 'branch_id' => $branch->id, 'kind' => $kind,
            'name' => $name, 'sort_order' => $order, 'is_active' => $active, 'lock_version' => 1, 'updated_by_user_id' => User::query()->value('id'),
            'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param list<Branch> $branches */
    private function staff(string $role, array $branches): User
    {
        $user = User::factory()->create([
            'organisation_id' => $this->organisation->id,
            'name' => 'Dummy Staff '.Str::random(6),
            'email' => 'dummy.'.Str::uuid().'@kpone.test',
        ]);
        $department = Department::query()->where('organisation_id', $this->organisation->id)->firstOrFail();
        $profile = StaffProfile::query()->forceCreate(['user_id' => $user->id, 'department_id' => $department->id, 'job_title' => 'Dummy Position']);
        foreach ($branches as $index => $branch) {
            StaffBranchAssignmentBootstrapper::create($profile, $branch, [
                'is_primary' => $index === 0, 'assignment_type' => 'permanent', 'valid_from' => now()->subDay()->toDateString(),
            ]);
        }
        $user->assignRole($role);

        return $user->refresh()->load('staffProfile');
    }
}
