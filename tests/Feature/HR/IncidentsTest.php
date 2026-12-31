<?php

namespace Tests\Feature\HR;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\HR\Discipline\Services\DisciplineService;
use App\Domain\HR\Incidents\IncidentPermissions;
use App\Domain\HR\Records\Services\DocumentService;
use App\Domain\HR\Records\Services\StaffFileService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\RowCopies;

/**
 * HR-10d incident reports (HR-PLAN 20.6; owner, 2026-11-10). Synthetic data only.
 */
class IncidentsTest extends VisitTestCase
{
    private const TEXT = 'SYNTHETIC-INCIDENT: a box of syringes fell from the top shelf in the store room.';

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(DocumentService::DISK);
        $this->travelTo(CarbonImmutable::parse('2026-11-10 09:00', $this->branch->timezone));
        $this->hr = $this->actor('hr_manager');
    }

    public function test_grants_are_exact_and_the_tv_account_gets_nothing(): void
    {
        $roles = PermissionCatalogue::roles();
        $holders = fn (string $p): array => collect($roles)->filter(fn (array $ps) => in_array($p, $ps, true))->keys()->sort()->values()->all();
        $this->assertSame(['director', 'hr_manager'], $holders(IncidentPermissions::MANAGE));
        $this->assertCount(15, $holders(IncidentPermissions::REPORT));
        $this->assertNotContains('queue_display', $holders(IncidentPermissions::REPORT));
        $this->assertFalse(PermissionCatalogue::isAdministrativeAuthority(IncidentPermissions::MANAGE));
        $this->selectBranch($this->actor('queue_display'));
        $this->get(route('hr.incidents.index'))->assertForbidden();
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->get(route('hr.incidents.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('HR/Incidents')
            ->where('incidents.tabs', ['mine'])->where('incidents.canManage', false)->where('incidents.reports', []));
        $this->post(route('hr.incidents.acknowledge', (string) Str::uuid()), [])->assertForbidden();
    }

    public function test_staff_report_managers_handle_and_the_reporter_sees_the_status_only(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->report(['occurred_on' => '2026-11-11'])->assertSessionHasErrors('occurred_on'); // tomorrow
        $this->report(['description' => 'short'])->assertSessionHasErrors('description');
        $this->report(['category' => 'gossip'])->assertSessionHasErrors('category');
        $this->report(['branch_id' => 'NOWHERE'])->assertSessionHasErrors('branch_id');
        $this->report()->assertSessionHasNoErrors();
        $incident = (string) DB::table('hr_incidents')->value('public_id');
        $row = DB::table('hr_incidents')->sole();
        $this->assertStringNotContainsString('SYNTHETIC', (string) $row->description_encrypted);
        $this->assertSame('2026-11-10 00:30:00', CarbonImmutable::parse((string) $row->occurred_at, 'UTC')->format('Y-m-d H:i:s')); // 08:30 Kuala Lumpur

        // The reporter cannot handle their own report.
        $this->post(route('hr.incidents.acknowledge', $incident), ['expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();

        $this->selectBranch($this->hr);
        $this->get(route('hr.incidents.index'))->assertInertia(fn (Assert $page) => $page->where('incidents.counts.open', 1)->has('incidents.reports', 1)
            ->missing('incidents.reports.0.description'));
        $this->post(route('hr.incidents.close', $incident), ['outcome' => 'Shelf fixed', 'expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('incident'); // acknowledge first
        $this->post(route('hr.incidents.acknowledge', $incident), ['expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post(route('hr.incidents.note', $incident), ['note' => 'SYNTHETIC-NOTE: checked the store room.', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post(route('hr.incidents.action', $incident), ['description' => 'Fit a shelf lip', 'owner_id' => $ca->id, 'due_on' => '2026-11-09',
            'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('due_on');
        $this->post(route('hr.incidents.action', $incident), ['description' => 'Fit a shelf lip', 'owner_id' => $ca->id, 'due_on' => '2026-11-14',
            'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $action = DB::table('hr_incident_actions')->sole();
        $this->post(route('hr.incidents.close', $incident), ['outcome' => 'Shelf fixed', 'expected_lock_version' => 2, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('incident'); // an action is still open
        $this->post(route('hr.incidents.action-done', [$incident, $action->public_id]), ['expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasNoErrors();
        $this->post(route('hr.incidents.close', $incident), ['outcome' => 'SYNTHETIC-OUTCOME: shelf lip fitted.', 'expected_lock_version' => 2, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasNoErrors();
        $this->post(route('hr.incidents.note', $incident), ['note' => 'Late', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('incident');
        $this->get(route('hr.incidents.show', $incident))->assertInertia(fn (Assert $page) => $page->component('HR/Incident')->where('incident.manager', true)
            ->where('incident.status', 'closed')->where('incident.outcome', 'SYNTHETIC-OUTCOME: shelf lip fitted.')->has('incident.notes', 1)->has('incident.actions', 1));

        // The reporter sees the status, never the notes, actions or outcome.
        $this->selectBranch($ca);
        $this->get(route('hr.incidents.show', $incident))->assertOk()->assertInertia(fn (Assert $page) => $page->where('incident.manager', false)
            ->where('incident.status', 'closed')->where('incident.description', self::TEXT)->missing('incident.notes')->missing('incident.actions')
            ->missing('incident.outcome'));
        $this->get(route('hr.incidents.index'))->assertInertia(fn (Assert $page) => $page->has('incidents.mine', 1)->where('incidents.mine.0.status', 'closed'));
        // Another staff member cannot open it.
        $this->selectBranch($this->actor('ca'));
        $this->get(route('hr.incidents.show', $incident))->assertForbidden();

        // The reporter's own views are not recorded; a manager's open is.
        $this->assertSame(['hr.incidents.reported', 'hr.incidents.acknowledged', 'hr.incidents.note_added', 'hr.incidents.action_added',
            'hr.incidents.action_done', 'hr.incidents.closed', 'hr.incidents.viewed'],
            DB::table('audit_logs')->where('event', 'like', 'hr.incidents.%')->orderBy('id')->pluck('event')->all());
        $this->assertStringNotContainsString('SYNTHETIC', DB::table('audit_logs')->get()->toJson());
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'hr.incidents.%')->whereNotNull('subject_id')->count());
    }

    public function test_patient_care_reports_are_listed_apart_for_clinical_review(): void
    {
        $this->selectBranch($this->actor('ca'));
        $this->report(['category' => 'patient_care'])->assertSessionHasNoErrors();
        $this->report()->assertSessionHasNoErrors();
        $this->selectBranch($this->hr);
        $this->get(route('hr.incidents.index', ['tab' => 'clinical']))->assertInertia(fn (Assert $page) => $page->where('incidents.counts.clinical', 1)
            ->where('incidents.counts.open', 1)->has('incidents.reports', 1)->where('incidents.reports.0.needsClinicalReview', true));
    }

    public function test_a_staff_conduct_report_is_linked_to_a_case_only_by_someone_who_handles_it(): void
    {
        $subject = $this->actor('ca');
        $worker = app(StaffFileService::class)->openFile($this->hr, ['user_id' => $subject->id, 'idempotency_key' => (string) Str::uuid()]);
        $case = app(DisciplineService::class)->open($this->hr, ['worker_id' => $worker->public_id, 'incident_on' => '2026-11-09',
            'allegation' => 'Synthetic allegation about conduct at the counter.', 'idempotency_key' => (string) Str::uuid()]);
        $reporter = $this->actor('ca');
        $this->selectBranch($reporter);
        $this->report(['category' => 'staff_conduct'])->assertSessionHasNoErrors();
        $this->report()->assertSessionHasNoErrors();
        [$conduct, $other] = DB::table('hr_incidents')->orderBy('id')->pluck('public_id')->all();

        $this->selectBranch($this->hr);
        $this->get(route('hr.incidents.show', $conduct))->assertInertia(fn (Assert $page) => $page->where('incident.link.canLink', true)
            ->where('incident.link.options.0.value', $case));
        $this->post(route('hr.incidents.link', $other), ['case_id' => $case, 'expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('case_id'); // not a staff-conduct report
        $this->post(route('hr.incidents.link', $conduct), ['case_id' => $case, 'expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('hr_incidents')->where('public_id', $conduct)->value('discipline_case_id'));
        $this->get(route('hr.incidents.show', $conduct))->assertInertia(fn (Assert $page) => $page->where('incident.link.linked', true)->where('incident.link.caseId', $case));
        $this->post(route('hr.incidents.link', $conduct), ['case_id' => $case, 'expected_lock_version' => 2, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('case_id'); // once
    }

    public function test_a_director_only_report_is_listed_read_and_handled_only_by_a_director(): void
    {
        $reporter = $this->actor('ca');
        $this->selectBranch($reporter);
        $this->report(['director_only' => '1'])->assertSessionHasErrors('director_only'); // staff conduct only
        $this->report(['category' => 'staff_conduct', 'director_only' => '1'])->assertSessionHasNoErrors();
        $incident = DB::table('hr_incidents')->sole();
        $this->assertTrue((bool) $incident->director_only);
        $this->get(route('hr.incidents.show', $incident->public_id))->assertOk(); // the reporter still sees the status

        $this->selectBranch($this->hr);
        $this->get(route('hr.incidents.index', ['tab' => 'open']))->assertInertia(fn (Assert $page) => $page->where('incidents.counts.open', 0)->where('incidents.reports', []));
        $this->get(route('hr.incidents.show', $incident->public_id))->assertNotFound();
        $this->post(route('hr.incidents.acknowledge', $incident->public_id), ['expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
        $this->post(route('hr.incidents.note', $incident->public_id), ['note' => 'Synthetic note.', 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
        // PostgreSQL refuses the same, whatever the application does.
        $this->assertRefused('23514', fn () => DB::table('hr_incidents')->where('id', $incident->id)->update(['status' => 'acknowledged',
            'acknowledged_by_user_id' => $this->hr->id, 'acknowledged_at' => now(), 'lock_version' => 2]));
        $this->assertRefused('23514', fn () => DB::table('hr_incident_notes')->insert(['organisation_id' => $incident->organisation_id, 'incident_id' => $incident->id,
            'body_encrypted' => Crypt::encryptString('x'), 'author_user_id' => $this->hr->id, 'created_at' => now()]));
        $this->assertRefused('P0001', fn () => DB::table('hr_incidents')->where('id', $incident->id)->update(['director_only' => false, 'lock_version' => 2]));

        $director = $this->actor('director');
        $this->selectBranch($director);
        $this->report(['category' => 'staff_conduct', 'director_only' => '1'])->assertSessionHasErrors('director_only'); // nobody else could handle it
        $this->get(route('hr.incidents.index', ['tab' => 'open']))->assertInertia(fn (Assert $page) => $page->where('incidents.counts.open', 1)
            ->where('incidents.reports.0.directorOnly', true));
        $this->get(route('hr.incidents.show', $incident->public_id))->assertOk()->assertInertia(fn (Assert $page) => $page->where('incident.directorOnly', true));
        $this->post(route('hr.incidents.acknowledge', $incident->public_id), ['expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasNoErrors();
        $this->assertSame('acknowledged', DB::table('hr_incidents')->where('id', $incident->id)->value('status'));
    }

    public function test_a_manager_who_may_not_handle_the_linked_case_is_not_told_of_it(): void
    {
        $director = $this->actor('director');
        $subject = $this->actor('director');
        $worker = app(StaffFileService::class)->openFile($director, ['user_id' => $subject->id, 'idempotency_key' => (string) Str::uuid()]);
        $case = app(DisciplineService::class)->open($director, ['worker_id' => $worker->public_id, 'incident_on' => '2026-11-09',
            'allegation' => "Synthetic allegation about a Director's conduct.", 'idempotency_key' => (string) Str::uuid()]);
        $this->selectBranch($this->actor('ca'));
        $this->report(['category' => 'staff_conduct'])->assertSessionHasNoErrors();
        $incident = (string) DB::table('hr_incidents')->value('public_id');

        $this->selectBranch($this->hr); // the HR Manager may not handle a Director's case, so is not offered it
        $this->get(route('hr.incidents.show', $incident))->assertInertia(fn (Assert $page) => $page->where('incident.link.options', []));
        $this->selectBranch($director);
        $this->post(route('hr.incidents.link', $incident), ['case_id' => $case, 'expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasNoErrors();
        $this->get(route('hr.incidents.show', $incident))->assertInertia(fn (Assert $page) => $page->where('incident.link.linked', true)->where('incident.link.caseId', $case));

        $this->selectBranch($this->hr);
        $this->get(route('hr.incidents.show', $incident))->assertInertia(fn (Assert $page) => $page->where('incident.link.linked', false)
            ->where('incident.link.caseId', null)->where('incident.link.canLink', false)->where('incident.link.options', []));
        $this->post(route('hr.incidents.link', $incident), ['case_id' => $case, 'expected_lock_version' => 2, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('case_id'); // still linked once
    }

    public function test_postgresql_keeps_the_history(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->report()->assertSessionHasNoErrors();
        $incident = DB::table('hr_incidents')->sole();

        $this->assertRefused('P0001', fn () => DB::table('hr_incidents')->where('id', $incident->id)->update(['description_encrypted' => Crypt::encryptString('x'), 'lock_version' => 2]));
        $this->assertRefused('P0001', fn () => DB::table('hr_incidents')->where('id', $incident->id)->update(['status' => 'closed', 'outcome_encrypted' => Crypt::encryptString('x'),
            'closed_by_user_id' => $this->hr->id, 'closed_at' => now(), 'lock_version' => 2])); // not acknowledged
        $this->assertRefused('P0001', fn () => DB::table('hr_incidents')->where('id', $incident->id)->delete());
        // The reporter never handles their own report.
        $this->assertRefused('23514', fn () => DB::table('hr_incident_notes')->insert(['organisation_id' => $incident->organisation_id, 'incident_id' => $incident->id,
            'body_encrypted' => Crypt::encryptString('x'), 'author_user_id' => $ca->id, 'created_at' => now()]));
        $this->assertRefused('23514', fn () => DB::table('hr_incidents')->where('id', $incident->id)->update(['status' => 'acknowledged',
            'acknowledged_by_user_id' => $ca->id, 'acknowledged_at' => now(), 'lock_version' => 2]));
        // A link only by someone who handles discipline.
        $finance = $this->actor('finance_officer');
        $subject = $this->actor('ca');
        $worker = app(StaffFileService::class)->openFile($this->hr, ['user_id' => $subject->id, 'idempotency_key' => (string) Str::uuid()]);
        $case = app(DisciplineService::class)->open($this->hr, ['worker_id' => $worker->public_id, 'incident_on' => '2026-11-09',
            'allegation' => 'Synthetic allegation for the link guard.', 'idempotency_key' => (string) Str::uuid()]);
        $caseId = (int) DB::table('hr_discipline_cases')->where('public_id', $case)->value('id');
        $this->assertRefused('23514', fn () => DB::table('hr_incidents')->where('id', $incident->id)->update(['discipline_case_id' => $caseId,
            'linked_by_user_id' => $finance->id, 'linked_at' => now(), 'lock_version' => 2]));
        // ... and only a staff-conduct report.
        $this->assertRefused('23514', fn () => DB::table('hr_incidents')->where('id', $incident->id)->update(['discipline_case_id' => $caseId,
            'linked_by_user_id' => $this->hr->id, 'linked_at' => now(), 'lock_version' => 2]));
        // Closing needs every action done; the reporter never marks one done.
        DB::table('hr_incidents')->where('id', $incident->id)->update(['status' => 'acknowledged', 'acknowledged_by_user_id' => $this->hr->id,
            'acknowledged_at' => now(), 'lock_version' => 2]);
        $actionId = DB::table('hr_incident_actions')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $incident->organisation_id,
            'incident_id' => $incident->id, 'description_encrypted' => Crypt::encryptString('x'), 'owner_user_id' => $this->hr->id, 'due_on' => '2026-11-12',
            'created_by_user_id' => $this->hr->id, 'created_at' => now(), 'lock_version' => 1]);
        $this->assertRefused('P0001', fn () => DB::table('hr_incidents')->where('id', $incident->id)->update(['status' => 'closed', 'outcome_encrypted' => Crypt::encryptString('x'),
            'closed_by_user_id' => $this->hr->id, 'closed_at' => now(), 'lock_version' => 3]));
        $this->assertRefused('23514', fn () => DB::table('hr_incident_actions')->where('id', $actionId)->update(['done_by_user_id' => $ca->id, 'done_at' => now(), 'lock_version' => 2]));
    }

    #[RequiresPhpExtension('gd')]
    public function test_photos_are_re_encoded_encrypted_and_at_most_three(): void
    {
        $this->selectBranch($this->actor('ca'));
        $photos = array_map(fn (int $i): UploadedFile => UploadedFile::fake()->image("photo{$i}.jpg", 40 + $i, 40), [1, 2, 3, 4]);
        $this->report([], $photos)->assertSessionHasErrors('photos');
        $this->report([], array_slice($photos, 0, 2))->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('hr_incident_photos')->count());
        $photo = DB::table('hr_incident_photos')->first();
        $this->assertStringStartsNotWith("\xFF\xD8", (string) Storage::disk(DocumentService::DISK)->get((string) $photo->stored_path)); // stored encrypted
        $incident = (string) DB::table('hr_incidents')->value('public_id');
        $this->get(route('hr.incidents.photos.show', [$incident, $photo->public_id]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->report([], [UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4\n%%EOF\n")])->assertSessionHasErrors('photos.0');
    }

    // ---- fixture ----

    public function test_a_tab_lists_its_reports_even_behind_more_than_500_newer_reports_of_another_tab(): void
    {
        // TEAM.md section 7 hardening: the tab is filtered in PostgreSQL before the 500-row limit, not after it.
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->report(['occurred_time' => '07:00'])->assertSessionHasNoErrors();
        $this->report(['occurred_time' => '07:30', 'category' => 'patient_care'])->assertSessionHasNoErrors();
        $older = (string) DB::table('hr_incidents')->where('category', 'workplace_safety')->value('public_id');
        RowCopies::copy('hr_incidents', (int) DB::table('hr_incidents')->where('category', 'patient_care')->value('id'), 500,
            ['occurred_at' => "t.occurred_at + g * interval '1 second'"]);

        $this->selectBranch($this->hr);
        $this->get(route('hr.incidents.index', ['tab' => 'open']))->assertInertia(fn (Assert $page) => $page->where('incidents.counts.open', 1)
            ->where('incidents.counts.clinical', 501)->has('incidents.reports', 1)->where('incidents.reports.0.id', $older));
        $this->get(route('hr.incidents.index', ['tab' => 'clinical']))->assertInertia(fn (Assert $page) => $page->has('incidents.reports', 500));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  list<UploadedFile>  $photos
     * @return TestResponse<Response>
     */
    public function test_the_open_report_beside_the_list_is_the_same_read_as_the_report_page(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->report()->assertSessionHasNoErrors();
        $incident = (string) DB::table('hr_incidents')->value('public_id');
        $viewed = fn (): int => DB::table('audit_logs')->where('event', 'hr.incidents.viewed')->count();

        // The reporter opens their own report beside their list: the status view, nothing recorded, no manager fields.
        $this->get(route('hr.incidents.index', ['tab' => 'mine', 'open' => $incident]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('HR/Incidents')
            ->where('incidents.open.id', $incident)->where('incidents.open.manager', false)->where('incidents.open.description', self::TEXT)
            ->missing('incidents.open.notes')->missing('incidents.open.actions')->missing('incidents.open.outcome'));
        $this->assertSame(0, $viewed());

        // A list without an id reads and records nothing; a malformed id is ignored, not an error.
        $this->selectBranch($this->hr);
        $this->get(route('hr.incidents.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('incidents.open', null));
        $this->get(route('hr.incidents.index', ['open' => 'not-a-uuid']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('incidents.open', null));
        $this->assertSame(0, $viewed());

        // A manager's open beside the list is the report page's own read: the same payload, recorded once, before it is shown.
        $shown = null;
        $this->get(route('hr.incidents.show', $incident))->assertOk()->assertInertia(function (Assert $page) use (&$shown) {
            $shown = $page->toArray()['props']['incident'];
        });
        $this->assertSame(1, $viewed());
        $opened = null;
        $this->get(route('hr.incidents.index', ['open' => $incident]))->assertOk()->assertInertia(function (Assert $page) use (&$opened) {
            $opened = $page->toArray()['props']['incidents']['open'];
        });
        $this->assertSame(2, $viewed()); // one more row for the one open, none for the list itself
        $this->assertSame($shown, $opened);
        $this->assertTrue($opened['manager']);
        $this->assertSame(self::TEXT, $opened['description']);

        // Someone who may not open it is refused exactly as the report page refuses, and nothing about it is returned.
        $this->selectBranch($this->actor('ca'));
        $this->get(route('hr.incidents.index', ['open' => $incident]))->assertForbidden();
        $this->assertSame(2, $viewed());
        $unknown = (string) Str::uuid(); // an unknown id gets exactly the answer the report page gives
        $this->get(route('hr.incidents.show', $unknown))->assertNotFound();
        $this->get(route('hr.incidents.index', ['open' => $unknown]))->assertNotFound();
    }

    public function test_a_director_only_report_cannot_be_opened_beside_the_list_by_the_hr_manager(): void
    {
        $reporter = $this->actor('ca');
        $this->selectBranch($reporter);
        $this->report(['category' => 'staff_conduct', 'director_only' => '1'])->assertSessionHasNoErrors();
        $incident = (string) DB::table('hr_incidents')->value('public_id');

        $this->selectBranch($this->hr);
        $this->get(route('hr.incidents.index', ['open' => $incident]))->assertNotFound(); // as /hr/incidents/{id}
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'hr.incidents.viewed')->count());

        $this->selectBranch($this->actor('director'));
        $this->get(route('hr.incidents.index', ['open' => $incident]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('incidents.open.directorOnly', true)
            ->where('incidents.open.manager', true));
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'hr.incidents.viewed')->count());
    }

    private function report(array $overrides = [], array $photos = []): TestResponse
    {
        return $this->post(route('hr.incidents.store'), ['branch_id' => (string) $this->branch->code, 'occurred_on' => '2026-11-10', 'occurred_time' => '08:30',
            'category' => 'workplace_safety', 'description' => self::TEXT, 'idempotency_key' => (string) Str::uuid(), 'photos' => $photos, ...$overrides]);
    }

    public function test_a_manager_adds_an_incident_type_and_switches_one_off_without_touching_old_reports(): void
    {
        $staff = $this->actor('ca');
        $add = fn (string $name): TestResponse => $this->post(route('hr.incidents.types.add'), ['name' => $name, 'idempotency_key' => (string) Str::uuid()]);
        $switch = fn (string $code, bool $active, int $lock): TestResponse => $this->post(route('hr.incidents.types.switch', $code),
            ['active' => $active, 'expected_lock_version' => $lock, 'idempotency_key' => (string) Str::uuid()]);

        // Staff neither see the list nor change it.
        $this->selectBranch($staff);
        $add('Verbal abuse by a visitor')->assertForbidden();
        $this->get(route('hr.incidents.index', ['tab' => 'types']))->assertInertia(fn (Assert $page) => $page->where('incidents.tab', 'mine')->where('incidents.types', null));

        $this->selectBranch($this->hr);
        $add('Verbal abuse by a visitor')->assertSessionHasNoErrors();
        $add('verbal  abuse by a visitor')->assertSessionHasErrors('name');
        $add('Near miss')->assertSessionHasErrors('name');
        $code = (string) DB::table('hr_incident_kinds')->value('code');
        $this->get(route('hr.incidents.index', ['tab' => 'types']))->assertInertia(fn (Assert $page) => $page->has('incidents.types', 6)->where('incidents.types.5.name', 'Verbal abuse by a visitor'));

        $this->selectBranch($staff);
        $this->report(['category' => $code])->assertSessionHasNoErrors();
        $this->report(['category' => 'near_miss', 'occurred_time' => '08:00'])->assertSessionHasNoErrors();

        // Switched off: nobody can choose it, and the reports already sent keep its name. A stale page is refused.
        $this->selectBranch($this->hr);
        $switch($code, false, 1)->assertSessionHasNoErrors();
        $switch($code, true, 1)->assertSessionHasErrors();
        $switch('near_miss', false, 0)->assertSessionHasNoErrors();
        $switch('patient_care', false, 0)->assertSessionHasErrors('incident');
        $switch('staff_conduct', false, 0)->assertSessionHasErrors('incident');
        $this->get(route('hr.incidents.index', ['tab' => 'open']))->assertInertia(fn (Assert $page) => $page->has('incidents.categories', 4)
            ->where('incidents.reports', fn ($rows) => collect($rows)->pluck('categoryLabel')->sort()->values()->all() === ['Near miss', 'Verbal abuse by a visitor']));
        $this->selectBranch($staff);
        $this->report(['category' => $code])->assertSessionHasErrors('category');
        $this->report(['category' => 'near_miss'])->assertSessionHasErrors('category');
        $this->assertRefused('23514', fn () => DB::table('hr_incidents')->insert(['category' => $code] + collect((array) DB::table('hr_incidents')->first())
            ->except('id')->merge(['public_id' => (string) Str::uuid()])->all()));

        $this->selectBranch($this->hr);
        $switch('near_miss', true, 1)->assertSessionHasNoErrors();
        $this->selectBranch($staff);
        $this->report(['category' => 'near_miss', 'occurred_time' => '08:10'])->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('hr_incidents')->count());
    }

    private function assertRefused(string $state, callable $write): void
    {
        try {
            DB::transaction(fn () => $write());
            $this->fail("Expected PostgreSQL to refuse with {$state}.");
        } catch (QueryException $e) {
            $this->assertSame($state, $e->errorInfo[0] ?? null, $e->getMessage());
        }
    }
}
