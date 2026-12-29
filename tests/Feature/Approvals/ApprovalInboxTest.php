<?php

namespace Tests\Feature\Approvals;

use App\Domain\Approvals\ApprovalInbox;
use App\Domain\Approvals\ApprovalSource;
use App\Domain\Approvals\ApprovalSources;
use App\Domain\Approvals\Sources\PatientMergeSource;
use App\Domain\DepartmentSpace\AccountMenuLinks;
use App\Domain\Patient\Services\PatientMergeService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Clinical\ClinicalTestCase;

/** APPR-1a: the inbox counts what the owning pages list, per person, and never grants access by itself. */
final class ApprovalInboxTest extends ClinicalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /** Something real waiting for a decision: a merge a CA proposed, decided by another person's CA Supervisor. */
    private function proposeMerge(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $kept = $this->patient();
        $other = $this->patient();
        app(PatientMergeService::class)->propose($ca, $kept->refresh(), [
            'kind' => 'merge', 'other_patient_number' => $other->patient_number, 'reason_code' => 'same_person_registered_twice',
            'expected_branch_id' => $this->branch->id, 'kept_lock_version' => $kept->lock_version, 'other_lock_version' => $other->refresh()->lock_version,
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    public function test_a_patient_merge_proposal_counts_for_another_supervisor_not_the_proposer(): void
    {
        $this->proposeMerge();
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);

        $this->assertSame(1, app(PatientMergeSource::class)->count($supervisor, $this->branch));
        $this->assertSame(1, PatientMergeSource::waitingFor($supervisor)->count());
        $this->assertSame(1, app(ApprovalInbox::class)->summary($supervisor)['total']);
        $this->assertTrue(app(ApprovalInbox::class)->summary($supervisor)['showNumber']);
    }

    public function test_counts_are_cached_per_person_and_cleared_when_that_person_decides(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $inbox = app(ApprovalInbox::class);
        $this->assertSame(0, $inbox->summary($supervisor)['total']);
        $this->proposeMerge();
        $this->assertSame(0, $inbox->summary($supervisor)['total'], 'a cached count may lag up to 60 seconds');
        ApprovalInbox::forget($supervisor);
        $this->assertSame(1, $inbox->summary($supervisor)['total']);
    }

    public function test_access_is_never_cached_a_role_without_the_permission_sees_nothing(): void
    {
        $this->proposeMerge();
        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($doctor);
        $this->assertSame(['sops_to_read', 'memos_to_read'], array_map(fn ($s) => $s->key(), app(ApprovalSources::class)->visibleTo($doctor, $this->branch))); // APPR-1d step 0, owner approved 2026-11-22
        $this->assertSame([], array_values(array_filter(app(ApprovalSources::class)->visibleTo($doctor, $this->branch), fn ($s) => $s->kind() === ApprovalSource::APPROVAL)));
        $this->actingAs($doctor)->getJson(route('approvals.count'))->assertOk()->assertJson(['showNumber' => false, 'total' => 0, 'areas' => []]);
    }

    public function test_the_count_endpoint_is_refused_to_the_tv_account(): void
    {
        $tv = $this->actor('queue_display');
        $this->selectBranch($tv);
        $this->actingAs($tv)->getJson(route('approvals.count'))->assertForbidden();
    }

    public function test_the_response_carries_no_names_amounts_or_reasons(): void
    {
        $this->proposeMerge();
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $body = $this->actingAs($supervisor)->getJson(route('approvals.count'))->assertOk()->getContent();
        foreach (['Synthetic', 'same_person_registered_twice'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $body);
        }
    }

    public function test_the_page_opens_for_a_decider_and_is_refused_to_others_and_the_tv(): void
    {
        $this->proposeMerge();
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $this->actingAs($supervisor)->get(route('approvals.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Approvals/Index')->where('sections.0.kind', 'approval')->where('sections.0.areas.0.sources.0.count', 1));
        $this->assertContains('/approvals', array_column(app(AccountMenuLinks::class)->for($supervisor)['links'], 'href'));
        foreach (['resident_doctor', 'queue_display'] as $role) {
            $user = $this->actor($role);
            $this->selectBranch($user);
            $this->actingAs($user)->get(route('approvals.index'))->assertForbidden();
            $this->assertNotContains('/approvals', array_column(app(AccountMenuLinks::class)->for($user)['links'], 'href'));
        }
    }
}
