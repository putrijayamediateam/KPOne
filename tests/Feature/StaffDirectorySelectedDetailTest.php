<?php

namespace Tests\Feature;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Identity\Models\StaffProfile;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\Department;
use App\Domain\Organisation\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\StaffBranchAssignmentBootstrapper;
use Tests\TestCase;

/** Stage 3: the Staff directory's selected-person panel (sign-in method, staff since, recent access changes). */
class StaffDirectorySelectedDetailTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $organisation;

    private Branch $cheras;

    private Branch $puchong;

    private Department $clinical;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureReferenceData();
        $this->organisation = Organisation::query()->where('code', 'KLINIK_PUTRIJAYA')->firstOrFail();
        $this->cheras = Branch::query()->where('code', 'CHERAS')->firstOrFail();
        $this->puchong = Branch::query()->where('code', 'PUCHONG')->firstOrFail();
        $this->clinical = Department::query()->where('code', 'CLINICAL')->firstOrFail();
    }

    public function test_the_selected_person_carries_sign_in_method_creation_date_and_recent_audit_without_secrets(): void
    {
        $director = $this->createStaff('director', [$this->cheras]);
        $subject = $this->createStaff('ca', [$this->cheras], 'aaa.selected@kpone.test');
        app(AuditRecorder::class)->record('staff.roles.synced', $subject, ['role_names' => ['ca'], 'password' => 'must-not-appear', 'token' => 'nope'], $director, $this->cheras);

        $this->actingAs($director)->get(route('staff.index', ['selected' => $subject->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selectedDetail.id', $subject->id)
            ->where('selectedDetail.signInConfiguration', fn ($value) => in_array($value, ['password', 'google_linked', 'google_awaiting_first_sign_in'], true))
            ->where('selectedDetail.createdAt', fn ($value) => is_string($value) && $value !== '')
            ->where('selectedDetail.recentAudit', fn ($rows) => collect($rows)->contains(fn ($row) => $row['event'] === 'staff.roles.synced'))
            ->missing('selectedDetail.password')
            ->missing('selectedDetail.recentAudit.0.metadata'));

        $payload = json_encode($this->actingAs($director)->get(route('staff.index', ['selected' => $subject->id]))->viewData('page')['props']['selectedDetail']);
        $this->assertStringNotContainsString('must-not-appear', (string) $payload);
        $this->assertStringNotContainsString('nope', (string) $payload);
    }

    public function test_an_audit_viewer_always_gets_a_list_never_null(): void
    {
        $director = $this->createStaff('director', [$this->cheras]);
        $subject = $this->createStaff('ca', [$this->cheras], 'aaa.quiet@kpone.test');

        $this->actingAs($director)->get(route('staff.index', ['selected' => $subject->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selectedDetail.id', $subject->id)
            ->where('selectedDetail.recentAudit', fn ($rows) => is_array($rows) || $rows instanceof Collection));
    }

    public function test_a_viewer_without_audit_access_gets_null_audit_so_the_card_is_hidden(): void
    {
        // Owner, 31 Dec 2026: Marketing no longer opens the Staff page; Store Admin reads it without audit access.
        $storeAdmin = $this->createStaff('store_admin', [$this->cheras]);
        $subject = $this->createStaff('ca', [$this->cheras], 'aaa.target@kpone.test');
        app(AuditRecorder::class)->record('staff.roles.synced', $subject, ['role_names' => ['ca']], $storeAdmin, $this->cheras);

        $this->actingAs($storeAdmin)->get(route('staff.index', ['selected' => $subject->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selectedDetail.id', $subject->id)
            ->where('selectedDetail.recentAudit', null));
    }

    public function test_an_id_that_is_not_on_the_page_or_not_visible_falls_back_to_the_first_row(): void
    {
        // A branch-scope viewer (Store Admin) cannot see staff of another branch, so that id must not be returned.
        $viewer = $this->createStaff('store_admin', [$this->cheras], 'aaa.first@kpone.test');
        $hidden = $this->createStaff('ca', [$this->puchong], 'zzz.hidden@kpone.test');

        $response = $this->actingAs($viewer)->get(route('staff.index', ['selected' => $hidden->id]))->assertOk();
        $firstId = $response->viewData('page')['props']['staff']['data'][0]['id'];
        $response->assertInertia(fn (Assert $page) => $page
            ->where('selectedDetail.id', $firstId));
        $this->assertNotSame($hidden->id, $firstId);

        $this->actingAs($viewer)->get(route('staff.index', ['selected' => 999999]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selectedDetail.id', fn ($id) => is_int($id)));
    }

    public function test_an_empty_result_has_no_selected_detail(): void
    {
        $director = $this->createStaff('director', [$this->cheras]);

        $this->actingAs($director)->get(route('staff.index', ['search' => 'no-such-person-anywhere']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selectedDetail', null));
    }

    /** @param  list<Branch>  $branches */
    private function createStaff(string $role, array $branches, ?string $email = null): User
    {
        $user = User::factory()->create([
            'organisation_id' => $this->organisation->id,
            'name' => 'Synthetic '.Str::random(8),
            'email' => $email ?? 'synthetic.'.Str::uuid().'@kpone.test',
        ]);
        $profile = StaffProfile::query()->forceCreate([
            'user_id' => $user->id,
            'department_id' => $this->clinical->id,
            'staff_number' => 'SYN-'.Str::upper(Str::random(8)),
            'job_title' => 'Synthetic Test Role',
        ]);

        foreach ($branches as $index => $branch) {
            StaffBranchAssignmentBootstrapper::create($profile, $branch, [
                'assignment_type' => 'permanent',
                'is_primary' => $index === 0,
                'valid_from' => now()->toDateString(),
            ]);
        }

        $user->assignRole($role);

        return $user->refresh()->load('staffProfile');
    }
}
