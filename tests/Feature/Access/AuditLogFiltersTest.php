<?php

namespace Tests\Feature\Access;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Tests\Feature\Visit\VisitTestCase;

/** CL3: the Audit logs filter bar narrows the existing organisation-wide list and never widens or unmasks it. */
class AuditLogFiltersTest extends VisitTestCase
{
    private User $director;

    private Branch $other;

    protected function setUp(): void
    {
        parent::setUp();
        Date::setTestNow('2026-11-27 04:00:00 UTC');
        $this->director = $this->actor('director');
        $this->other = Branch::query()->where('organisation_id', $this->organisation->id)->where('code', 'PUCHONG')->firstOrFail();
        $this->selectBranch($this->director);
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    private function row(string $event, string $occurredAt, ?Branch $branch = null, ?User $actor = null): AuditLog
    {
        return AuditLog::query()->create([
            'organisation_id' => $this->organisation->id,
            'branch_id' => $branch?->id,
            'actor_user_id' => ($actor ?? $this->director)->id,
            'event' => $event,
            'occurred_at' => $occurredAt,
        ]);
    }

    /** @return array<string, mixed> */
    private function props(array $query): array
    {
        return $this->actingAs($this->director)->get(route('audit-logs.index', $query))
            ->assertOk()->viewData('page')['props'];
    }

    /** @return list<string> */
    private function events(array $query): array
    {
        return collect($this->props($query)['logs']['data'])->pluck('event')->all();
    }

    public function test_event_prefix_date_range_and_branch_narrow_the_list(): void
    {
        $this->row('staff.status.changed', '2026-11-20 03:00:00', $this->branch);
        $this->row('staff.role.synced', '2026-11-25 03:00:00', $this->other);
        $this->row('queue.called', '2026-11-26 03:00:00', $this->branch);

        $this->assertEqualsCanonicalizing(['staff.status.changed', 'staff.role.synced'], array_values(array_intersect(
            $this->events(['event' => 'staff.']),
            ['staff.status.changed', 'staff.role.synced'],
        )));
        $this->assertSame(['queue.called'], array_values(array_intersect($this->events(['from' => '2026-11-26', 'to' => '2026-11-26']), ['staff.status.changed', 'staff.role.synced', 'queue.called'])));
        $this->assertSame(['staff.role.synced'], array_values(array_intersect($this->events(['branch' => $this->other->id]), ['staff.status.changed', 'staff.role.synced', 'queue.called'])));
    }

    public function test_an_underscore_in_the_prefix_is_not_a_wildcard(): void
    {
        $this->row('queue_x.called', '2026-11-26 03:00:00');
        $this->row('queueXx.called', '2026-11-26 03:01:00');

        $this->assertSame(['queue_x.called'], array_values(array_intersect($this->events(['event' => 'queue_x']), ['queue_x.called', 'queueXx.called'])));
    }

    public function test_the_actor_filter_never_unmasks_financial_or_clinical_events(): void
    {
        $this->row('staff.status.changed', '2026-11-26 03:00:00');
        $this->row('billing.invoice.finalised', '2026-11-26 03:01:00');
        $this->row('dispensary.completed', '2026-11-26 03:02:00');

        $events = $this->events(['actor' => $this->director->id]);

        $this->assertContains('staff.status.changed', $events);
        $this->assertNotContains('billing.invoice.finalised', $events);
        $this->assertNotContains('dispensary.completed', $events);
    }

    public function test_invalid_input_is_refused_and_a_hidden_branch_cannot_be_filtered(): void
    {
        foreach ([
            ['branch' => 999999],
            ['event' => 'Bad Event%'],
            ['from' => '2026-11-26', 'to' => '2026-11-01'],
            ['from' => 'not-a-date'],
            ['actor' => 'abc'],
        ] as $query) {
            $this->actingAs($this->director)->getJson(route('audit-logs.index', $query))->assertUnprocessable();
        }
    }

    public function test_the_page_returns_the_filters_branch_options_and_no_raw_metadata(): void
    {
        $log = $this->row('staff.status.changed', '2026-11-26 03:00:00', $this->branch);
        $log->forceFill(['metadata' => ['password' => 'secret-value']])->saveQuietly();

        $response = $this->actingAs($this->director)->get(route('audit-logs.index', ['event' => 'staff.', 'branch' => $this->branch->id]))->assertOk();
        $props = $response->viewData('page')['props'];

        $this->assertSame('staff.', $props['filters']['event']);
        $this->assertSame($this->branch->id, $props['filters']['branch']);
        $this->assertStringNotContainsString('secret-value', $response->getContent());
        $this->assertContains($this->branch->id, collect($props['branchOptions'])->pluck('id')->all());
    }

    public function test_a_user_without_the_audit_permission_is_still_refused(): void
    {
        $this->actingAs($this->actor('ca'))->get(route('audit-logs.index', ['event' => 'staff.']))->assertForbidden();
    }
}
