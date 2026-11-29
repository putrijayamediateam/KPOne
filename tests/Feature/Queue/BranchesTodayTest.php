<?php

namespace Tests\Feature\Queue;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\PublicCheckInLink;
use App\Domain\Organisation\Services\PublicCheckInLinkService;
use App\Domain\Patient\Models\PublicIntakeSession;
use App\Domain\Patient\Models\PublicPatientIntake;
use App\Domain\Queue\Services\QueueEntryService;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitDirectoryService;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * REG-STAGE4: "Today by branch" on the Registration board. Counts only, for an account that holds both
 * `visits.view.branch` and `branch_context.switch.organisation`; everyone else gets null and no table.
 */
class BranchesTodayTest extends QueueTestCase
{
    private function otherBranch(): Branch
    {
        return Branch::query()->where('organisation_id', $this->organisation->id)
            ->where('code', '!=', $this->branch->code)->where('is_active', true)->orderBy('code')->firstOrFail();
    }

    private function rowFor(array $today, Branch $branch): array
    {
        return collect($today['branches'])->firstWhere('code', $branch->code);
    }

    private function pendingIntake(Branch $branch, string $status = 'pending'): void
    {
        config(['public-intake.enabled' => true]);
        $director = $this->actor('director', $branch);
        $this->selectBranch($director, $branch);
        $link = PublicCheckInLink::query()->where('branch_id', $branch->id)->first()
            ?? app(PublicCheckInLinkService::class)->issue($director, $branch, 'Synthetic branches-today test')['link'];
        $session = PublicIntakeSession::query()->create([
            'public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'branch_id' => $branch->id, 'public_checkin_link_id' => $link->id,
            'nonce_digest' => hash('sha256', (string) Str::uuid()), 'status_receipt_digest' => hash('sha256', (string) Str::uuid()), 'submission_idempotency_key' => (string) Str::uuid(), 'expires_at' => now()->addDay(), 'consumed_at' => now(),
        ]);
        PublicPatientIntake::query()->create([
            'public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'branch_id' => $branch->id, 'public_checkin_link_id' => $link->id, 'public_intake_session_id' => $session->id,
            'status' => $status, 'submission_type' => 'patient', 'encrypted_payload' => ['patient' => ['full_name' => 'Synthetic Branches Today Person']], 'payload_fingerprint' => hash('sha256', (string) Str::uuid()), 'privacy_notice_version' => 'synthetic-test',
            'consented_at' => now(), 'submitted_at' => now(), 'expires_at' => now()->addDay(), 'payload_purge_at' => now()->addDays(30),
        ]);
    }

    public function test_the_director_sees_counts_for_every_branch_with_the_board_tab_rules(): void
    {
        try {
            Date::setTestNow('2026-11-05 03:00:00 UTC');
            $ca = $this->actor('ca');
            $doctor = $this->doctor();
            $waiting = $this->send($ca, $this->consultationVisit($ca, $doctor));
            $waiting->forceFill(['queued_at' => now()->subMinutes(61)])->save();
            $younger = $this->send($ca, $this->consultationVisit($ca, $doctor));
            $younger->forceFill(['queued_at' => now()->subMinutes(10)])->save();
            $servingVisit = $this->consultationVisit($ca, $doctor);
            $serving = $this->send($ca, $servingVisit);
            $supervisor = $this->actor('ca_supervisor');
            $this->selectBranch($supervisor);
            app(QueueEntryService::class)->call($supervisor, $servingVisit->refresh(), [
                'expected_branch_id' => $this->branch->id,
                'visit_lock_version' => $servingVisit->lock_version,
                'queue_lock_version' => $serving->lock_version,
            ]);
            $this->consultationVisit($ca, $doctor); // registered, not sent to waiting
            Visit::query()->where('id', $this->consultationVisit($ca, $doctor)->id)->update([
                'status' => Visit::STATUS_COMPLETED, 'completed_at' => now(), 'completed_by_user_id' => $ca->id, 'completion_evidence' => json_encode(['synthetic' => true]),
            ]);
            Visit::query()->where('id', $this->consultationVisit($ca, $doctor)->id)->update([
                'status' => Visit::STATUS_CANCELLED, 'cancelled_at' => now(), 'cancelled_by_user_id' => $ca->id, 'cancellation_reason' => 'Synthetic cancellation',
            ]);
            // A visit registered yesterday (branch-local) is not "today".
            $old = $this->consultationVisit($ca, $doctor);
            Visit::query()->where('id', $old->id)->update(['registered_at' => now()->subDay()->subHours(4)]);

            $other = $this->otherBranch();
            Visit::factory()->create(['branch_id' => $other->id, 'registered_at' => now()->subHour(), 'status' => Visit::STATUS_REGISTERED]);

            $director = $this->actor('director');
            $this->selectBranch($director);
            $today = app(VisitDirectoryService::class)->branchesToday($director);

            $this->assertNotNull($today);
            $here = $this->rowFor($today, $this->branch);
            $this->assertSame(5, $here['registered']); // 2 waiting, 1 serving, 1 registered, 1 completed; cancelled and yesterday's are excluded
            $this->assertSame(2, $here['waiting']);
            $this->assertSame(1, $here['serving']);
            $this->assertSame(1, $here['completed']);
            $this->assertSame(61, $here['longestWaitMinutes']);
            $there = $this->rowFor($today, $other);
            $this->assertSame(1, $there['registered']);
            $this->assertSame(0, $there['waiting']);
            $this->assertNull($there['longestWaitMinutes']);
            $this->assertSame(6, $today['totals']['registered']);
            $this->assertSame(2, $today['totals']['waiting']);
            // Counts only: nothing in the payload names a patient or a visit.
            $json = json_encode($today);
            $this->assertDoesNotMatchRegularExpression('/\+?60\d{8,}/', $json);
            foreach ($today['branches'] as $row) {
                $this->assertSame(['code', 'name', 'registered', 'waiting', 'serving', 'completed', 'longestWaitMinutes'], array_keys($row));
            }
            $this->assertStringNotContainsString('KPV-', $json);
            $this->assertStringNotContainsString('Synthetic Visit Patient', $json);
        } finally {
            Date::setTestNow();
        }
    }

    public function test_accounts_that_only_see_their_own_branch_get_no_table(): void
    {
        foreach (['ca', 'ca_supervisor', 'resident_doctor', 'branch_manager', 'medical_assistant'] as $role) {
            $actor = $this->actor($role);
            $this->assertNull(app(VisitDirectoryService::class)->branchesToday($actor), $role);
        }
    }

    public function test_an_organisation_account_without_the_visit_view_gets_no_table(): void
    {
        // Store Admin switches branches organisation-wide but cannot open the Registration board.
        $storeAdmin = $this->actor('store_admin');
        $this->assertTrue($storeAdmin->can('branch_context.switch.organisation'));
        $this->assertFalse($storeAdmin->can('visits.view.branch'));
        $this->assertNull(app(VisitDirectoryService::class)->branchesToday($storeAdmin));
    }

    public function test_qr_counts_cover_only_reviewable_intakes_per_branch(): void
    {
        $other = $this->otherBranch();
        $this->pendingIntake($this->branch, 'pending');
        $this->pendingIntake($this->branch, 'under_review');
        $this->pendingIntake($other, 'pending');
        $this->pendingIntake($other, 'correction_required');
        $this->pendingIntake($other, 'expired');

        $director = $this->actor('director');
        $this->selectBranch($director);
        $qr = app(VisitDirectoryService::class)->branchesToday($director)['qr'];

        $this->assertSame(2, collect($qr['branches'])->firstWhere('code', $this->branch->code)['pending']);
        $this->assertSame(2, collect($qr['branches'])->firstWhere('code', $other->code)['pending']);
        $this->assertSame(4, $qr['total']);
        // Counts only: the intakes carry a synthetic name and no payload field reaches the counts.
        $json = json_encode($qr);
        $this->assertStringNotContainsString('Synthetic Branches Today Person', $json);
        $this->assertSame([], array_diff(array_keys($qr), ['branches', 'total']));
        foreach ($qr['branches'] as $row) {
            $this->assertSame(['code', 'name', 'pending'], array_keys($row));
        }
    }

    public function test_registration_page_passes_the_table_only_to_the_all_branch_account(): void
    {
        $director = $this->actor('director');
        $this->selectBranch($director);
        $this->get('/registration')->assertInertia(fn (Assert $page) => $page
            ->component('Registration/Index')
            ->has('branchesToday.branches')
            ->where('branchesToday.totals.registered', 0));

        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->get('/registration')->assertInertia(fn (Assert $page) => $page
            ->component('Registration/Index')
            ->where('branchesToday', null));
    }

    public function test_a_partial_reload_for_the_counts_returns_only_the_counts(): void
    {
        $director = $this->actor('director');
        $this->selectBranch($director);
        $response = $this->get('/registration', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'Registration/Index',
            'X-Inertia-Partial-Data' => 'branchesToday',
        ])->assertOk();

        $props = $response->json('props');
        $this->assertArrayHasKey('branchesToday', $props);
        $this->assertArrayNotHasKey('visits', $props);
        $this->assertArrayNotHasKey('qrIntakes', $props);
    }

    public function test_a_full_page_load_still_carries_every_original_registration_prop(): void
    {
        // The page props became closures so a partial reload can skip the board query; a normal load must be unchanged.
        $director = $this->actor('director');
        $this->selectBranch($director);
        $this->get('/registration')->assertInertia(fn (Assert $page) => $page
            ->component('Registration/Index')
            ->has('visits.data')
            ->has('visits.total')
            ->has('visits.tabCounts')
            ->has('options.branch')
            ->has('options.doctors')
            ->where('canCreate', true)
            ->has('qrIntakes.items')
            ->has('qrIntakes.pendingCount')
            ->has('branchesToday.branches'));

        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->get('/registration')->assertInertia(fn (Assert $page) => $page
            ->has('visits.data')
            ->has('options.branch')
            ->where('canCreate', true)
            ->has('qrIntakes.items')
            ->where('branchesToday', null));

        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($doctor);
        $this->get('/registration')->assertInertia(fn (Assert $page) => $page
            ->has('visits.data')
            ->where('qrIntakes', null)
            ->where('branchesToday', null));
    }
}
