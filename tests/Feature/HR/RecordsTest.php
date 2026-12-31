<?php

namespace Tests\Feature\HR;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\Audit\AuditRecorder;
use App\Domain\HR\Credentials\CredentialPermissions;
use App\Domain\HR\Dashboard\HrPriorityActions;
use App\Domain\HR\Records\Models\BankDetail;
use App\Domain\HR\Records\Models\PersonalDetails;
use App\Domain\HR\Records\Models\Worker;
use App\Domain\HR\Records\RecordPermissions;
use App\Domain\HR\Records\Services\RecordSupport;
use App\Domain\Organisation\Models\Organisation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\Feature\Visit\VisitTestCase;

/**
 * HR-4a staff files (owner, 2026-11-06; HR-PLAN section 11). Synthetic `.test` identities and made-up numbers only.
 * The clock is frozen in Kuala Lumpur so every date is branch-local.
 */
class RecordsTest extends VisitTestCase
{
    private const IC = '900101145678';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-08 09:00', $this->branch->timezone));
    }

    public function test_the_permissions_are_exact_and_each_role_sees_its_tabs(): void
    {
        $holders = fn (string $permission): array => collect(PermissionCatalogue::roles())->filter(fn (array $p) => in_array($permission, $p, true))->keys()->sort()->values()->all();
        $this->assertSame(['director', 'hr_manager'], $holders(RecordPermissions::VIEW_ORGANISATION));
        $this->assertSame(['director', 'hr_manager'], $holders(RecordPermissions::MANAGE));
        $this->assertNotContains('queue_display', $holders(RecordPermissions::VIEW_OWN));
        $this->assertCount(15, $holders(RecordPermissions::VIEW_OWN));
        foreach ([RecordPermissions::VIEW_ORGANISATION, RecordPermissions::MANAGE, RecordPermissions::VIEW_OWN] as $permission) {
            $this->assertFalse(PermissionCatalogue::isAdministrativeAuthority($permission));
        }
        $this->assertEqualsCanonicalizing(['director', 'hr_manager'], Role::query()->whereHas('permissions', fn ($q) => $q->where('name', RecordPermissions::MANAGE))->pluck('name')->all());

        $this->selectBranch($this->actor('hr_manager'));
        $this->get(route('hr.records.index', ['tab' => 'files']))->assertOk()->assertInertia(fn (Assert $page) => $page->component('HR/Records')
            ->where('records.tabs', ['my', 'files'])->where('records.tab', 'files')->where('records.files.rows', [])->where('records.my', null));
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->get(route('hr.records.index', ['tab' => 'files']))->assertInertia(fn (Assert $page) => $page->where('records.tabs', ['my'])->where('records.files', null));
        // My payslips opens on its own, without the personal details; only a file manager lands on Staff files.
        $this->get(route('hr.records.index', ['tab' => 'payslips']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.tab', 'payslips')->where('records.payslips', [])->where('records.my', null));
        $this->get(route('hr.records.index'))->assertInertia(fn (Assert $page) => $page->where('records.tab', 'my'));
        $this->post(route('hr.records.files.store'), ['user_id' => $ca->id, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->get(route('hr.records.show', (string) Str::uuid()))->assertForbidden();
        $this->post(route('hr.records.show-value', (string) Str::uuid()), ['field' => 'identity'])->assertForbidden();
        $this->selectBranch($this->actor('queue_display'));
        $this->get(route('hr.records.index'))->assertForbidden();
        $this->post(route('hr.records.my.corrections.store'), ['idempotency_key' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_a_file_is_opened_once_per_account_and_hr_never_changes_the_account(): void
    {
        $hr = $this->actor('hr_manager');
        $ca = $this->actor('ca');
        $tv = $this->actor('queue_display');
        $before = $this->untouched();

        $key = (string) Str::uuid();
        $this->open($hr, $ca, $key)->assertRedirect();
        $this->open($hr, $ca, $key)->assertSessionHasNoErrors(); // a retry opens nothing new
        $this->assertSame(1, Worker::query()->where('user_id', $ca->id)->count());
        $this->open($hr, $ca)->assertSessionHasErrors(['user_id' => "{$ca->name} already has a staff file."]);
        $this->open($hr, $tv)->assertSessionHasErrors(['user_id' => 'The TV account has no staff file.']);
        $this->selectBranch($hr);
        $this->post(route('hr.records.locums.store'), ['display_name' => 'Dr Locum Synthetic', 'phone' => '012-345 6789', 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $locum = Worker::query()->where('kind', 'locum')->firstOrFail();
        $this->assertNull($locum->user_id);
        $this->assertSame('0123456789', $locum->locum_phone_encrypted);
        $this->assertStringNotContainsString('0123456789', (string) DB::table('hr_workers')->where('id', $locum->id)->value('locum_phone_encrypted'));

        $this->get(route('hr.records.index', ['tab' => 'files']))->assertInertia(fn (Assert $page) => $page->has('records.files.rows', 2)
            // Rows are sorted by name and the other name is random, so the locum row is found by name, not position.
            ->where('records.files.rows', fn ($rows): bool => collect($rows)->contains(fn ($r): bool => $r['name'] === 'Dr Locum Synthetic' && $r['role'] === 'Locum' && $r['status'] === 'none')));
        $this->assertRefused('23505', fn () => DB::table('hr_workers')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $ca->organisation_id, 'user_id' => $ca->id,
            'kind' => 'staff', 'created_by_user_id' => $hr->id, 'created_at' => now(), 'updated_at' => now()]));
        $this->assertRefused('23514', fn () => DB::table('hr_workers')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $ca->organisation_id, 'user_id' => null,
            'kind' => 'staff', 'created_by_user_id' => $hr->id, 'created_at' => now(), 'updated_at' => now()]));
        $this->assertRefused('P0001', fn () => DB::table('hr_workers')->where('id', $locum->id)->delete());
        $this->assertRefused('P0001', fn () => DB::table('hr_workers')->where('id', $locum->id)->update(['kind' => 'staff']));
        $this->assertSame($before, $this->untouched());
    }

    public function test_nobody_manages_their_own_file_and_the_director_and_hr_files_are_protected(): void
    {
        $director = $this->actor('director');
        $director2 = $this->actor('director');
        $hr = $this->actor('hr_manager');
        $hr2 = $this->actor('hr_manager');
        $hrWorker = $this->workerFor($director, $hr);
        $directorWorker = $this->workerFor($director2, $director);

        $this->open($hr, $hr2)->assertRedirect();
        $hr3 = $this->actor('hr_manager');
        $this->open($hr3, $hr3)->assertSessionHasErrors(['records' => 'You may not manage your own staff file. Ask someone else, or use My HR details.']);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'authorization.denied')->where('actor_user_id', $hr3->id)->count());
        $this->assertSame(0, Worker::query()->where('user_id', $hr3->id)->count());
        $this->period($hr, $hrWorker, ['type' => 'permanent', 'starts_on' => '2026-01-01'])->assertSessionHasErrors(['records' => 'You may not manage your own staff file. Ask someone else, or use My HR details.']);
        $this->period($hr, $directorWorker, ['type' => 'permanent', 'starts_on' => '2026-01-01'])->assertSessionHasErrors(['records' => "Only a Director may change a Director's staff file."]);
        $this->period($hr2, $hrWorker, ['type' => 'permanent', 'starts_on' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->period($director2, $directorWorker, ['type' => 'permanent', 'starts_on' => '2026-01-01'])->assertSessionHasNoErrors();

        // Rule 3 holds on every write, not only periods (Suresh, S7), and the page offers no control that would be refused.
        $this->personal($hr, $directorWorker, ['nationality' => 'Malaysian'])->assertSessionHasErrors(['records' => "Only a Director may change a Director's staff file."]);
        $this->bank($hr, $directorWorker, [])->assertSessionHasErrors(['records' => "Only a Director may change a Director's staff file."]);
        $this->selectBranch($hr);
        $this->post(route('hr.records.positions.store', $directorWorker->public_id), ['title' => 'Director', 'from_date' => '2026-01-01', 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors(['records' => "Only a Director may change a Director's staff file."]);
        $this->bank($director2, $directorWorker, [])->assertSessionHasNoErrors();
        $directorBank = BankDetail::query()->where('worker_id', $directorWorker->id)->firstOrFail();
        $this->decideBank($hr, $directorWorker, $directorBank, 'confirm')->assertSessionHasErrors(['records' => "Only a Director may change a Director's staff file."]);
        $this->get(route('hr.records.show', $directorWorker->public_id))->assertInertia(fn (Assert $page) => $page->where('file.canManage', false)
            ->where('file.manageRefusal', "Only a Director may change a Director's staff file."));
        $newDirector = $this->actor('director');
        $this->get(route('hr.records.index', ['tab' => 'files']))->assertInertia(fn (Assert $page) => $page
            ->where('records.files.withoutFile', fn ($list) => collect($list)->pluck('id')->intersect([$newDirector->id, $hr->id])->isEmpty() && collect($list)->pluck('id')->contains($hr3->id)));
        $this->assertSame(0, BankDetail::query()->where('worker_id', $directorWorker->id)->where('status', 'confirmed')->count());

        // The manager opening their own file sees it read only (no manage controls).
        $this->selectBranch($hr);
        $this->get(route('hr.records.show', $hrWorker->public_id))->assertInertia(fn (Assert $page) => $page->component('HR/StaffFile')
            ->where('file.isSelf', true)->where('file.canManage', false));

        // Staff files (owner, 29 Dec 2026): the list beside the file is the same list as the Staff files tab, by name, with role,
        // status and what needs attention in words and nothing else (no pay, bank or identity).
        $everyone = Worker::query()->where('organisation_id', $hr->organisation_id)->count();
        $this->get(route('hr.records.show', $hrWorker->public_id))->assertInertia(fn (Assert $page) => $page
            ->where('files.total', $everyone)
            ->where('files.rows', fn ($rows) => count($rows) === $everyone
                && collect($rows)->every(fn ($r) => array_keys($r) === ['id', 'name', 'kind', 'role', 'type', 'typeLabel', 'status', 'statusLabel', 'probationEndsOn', 'hasLocumPhone', 'branchId', 'branch', 'attention'])
                && collect($rows)->firstWhere('id', $directorWorker->public_id)['role'] === 'Director'
                && collect($rows)->firstWhere('id', $hrWorker->public_id)['role'] === 'HR Manager'
                && collect($rows)->pluck('name')->all() === collect($rows)->pluck('name')->sortBy(fn ($n) => mb_strtolower($n))->values()->all()));
    }

    public function test_a_staff_file_shows_only_the_tabs_of_modules_the_viewer_holds_and_none_on_their_own_file(): void
    {
        $hr = $this->actor('hr_manager');
        $director = $this->actor('director');
        $caWorker = $this->workerFor($hr, $this->actor('ca'));
        $own = $this->workerFor($director, $hr);
        $directorWorker = $this->workerFor($this->actor('director'), $director);
        $this->selectBranch($hr);
        $this->post(route('hr.records.locums.store'), ['display_name' => 'Dr Locum Synthetic', 'phone' => '012-345 6789', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $locum = Worker::query()->where('kind', 'locum')->firstOrFail();
        $tabs = fn (Worker $w, array $expected) => $this->get(route('hr.records.show', $w->public_id))->assertOk()->assertInertia(fn (Assert $page) => $page->where('file.moreTabs', $expected));

        $tabs($caWorker, ['leave', 'credentials', 'training', 'pay', 'letters']);
        $tabs($locum, ['credentials', 'training', 'letters', 'locum_pay']);
        $tabs($own, []);
        // A Director's pay and letters stay out for the HR Manager, as in Payroll and Letters.
        $tabs($directorWorker, ['leave', 'credentials', 'training']);
        $this->get(route('hr.records.show', [$directorWorker->public_id, 'tab' => 'pay']))->assertInertia(fn (Assert $page) => $page->where('file.tab', 'employment')->where('file.more', null));
        foreach (['leave', 'credentials', 'training', 'pay', 'letters'] as $tab) {
            $this->get(route('hr.records.show', [$caWorker->public_id, 'tab' => $tab]))->assertInertia(fn (Assert $page) => $page->where('file.tab', $tab)->has('file.more'));
        }
        $this->get(route('hr.records.show', [$locum->public_id, 'tab' => 'locum_pay']))->assertInertia(fn (Assert $page) => $page->where('file.tab', 'locum_pay')->has('file.more.total'));
        $this->get(route('hr.records.show', $caWorker->public_id))->assertInertia(fn (Assert $page) => $page
            ->where('file.tiles', fn ($tiles) => collect($tiles)->pluck('label')->all() === ['Works today', 'Credentials', 'Employed since', 'Late this month', 'Claims waiting']));

        // Without the module's permission its tab and its tile are gone, not greyed.
        Role::findByName('hr_manager')->revokePermissionTo(CredentialPermissions::MANAGE);
        $hr->unsetRelations();
        $this->get(route('hr.records.show', $caWorker->public_id))->assertInertia(fn (Assert $page) => $page->where('file.moreTabs', ['leave', 'training', 'pay', 'letters'])
            ->where('file.tiles', fn ($tiles) => ! collect($tiles)->pluck('label')->contains('Credentials')));
    }

    public function test_tax_epf_and_socso_numbers_are_encrypted_never_in_the_page_and_shown_with_an_audit_row(): void
    {
        $hr = $this->actor('hr_manager');
        $worker = $this->workerFor($hr, $this->actor('ca'));
        $numbers = ['tax_number' => 'IG 98765432100', 'epf_number' => '87654321', 'socso_number' => 'S7654321'];

        $this->personal($hr, $worker, ['tax_number' => '<b>1</b>'])->assertSessionHasErrors(['tax_number' => 'Use letters, digits and dashes only.']);
        $this->personal($hr, $worker, $numbers)->assertSessionHasNoErrors();
        $raw = (string) json_encode((array) DB::table('hr_personal_details')->where('worker_id', $worker->id)->first());
        $response = $this->get(route('hr.records.show', [$worker->public_id, 'tab' => 'personal']))
            ->assertInertia(fn (Assert $page) => $page->where('file.personal.taxNumber', true)->where('file.personal.epfNumber', true)->where('file.personal.socsoNumber', true));
        $page = (string) $response->getContent();
        foreach ($numbers as $field => $number) {
            $this->assertStringNotContainsString($number, $raw);
            $this->assertStringNotContainsString($number, $page);
            $before = DB::table('audit_logs')->where('event', 'hr.records.value_shown')->count();
            $this->postJson(route('hr.records.show-value', $worker->public_id), ['field' => $field])->assertOk()->assertJsonPath('value', $number);
            $this->assertSame($before + 1, DB::table('audit_logs')->where('event', 'hr.records.value_shown')->count());
        }
        $this->assertNoValuesInEvidence(array_values($numbers));

        // A refused form goes back to the page it was on: Staff files shows the first person on /hr/records itself.
        $this->from('/hr/records?tab=files')->personal($hr, $worker, ['tax_number' => '<b>1</b>'])->assertRedirect('/hr/records?tab=files');
    }

    public function test_a_contract_that_ends_within_sixty_days_is_renewed_from_the_day_after_and_the_card_goes(): void
    {
        $hr = $this->actor('hr_manager');
        $ca = $this->actor('ca');
        $worker = $this->workerFor($hr, $ca);
        $show = fn () => $this->get(route('hr.records.show', $worker->public_id));
        // Today is 8 Mar 2027: 7 May is 60 days away.
        $this->period($hr, $worker, ['type' => 'contract', 'starts_on' => '2026-05-08', 'ends_on' => '2027-05-07', 'end_reason' => 'contract_ended'])
            ->assertSessionHasNoErrors()->assertRedirect(route('hr.records.show', ['worker' => $worker->public_id, 'tab' => 'employment']));
        $show()->assertInertia(fn (Assert $page) => $page->where('file.contractEnding', ['typeLabel' => 'Contract', 'endsOn' => '2027-05-07', 'daysLeft' => 60,
            'startsOn' => '2027-05-08', 'suggestedEnd' => '2028-05-07', 'types' => [['value' => 'contract', 'label' => 'Contract'], ['value' => 'permanent', 'label' => 'Permanent']]]));
        $line = fn (): ?array => collect(app(HrPriorityActions::class)->for($hr, [], today($this->branch->timezone)->toDateString(), [], ['sops' => null, 'accountsToConfirm' => null]))
            ->first(fn (array $l): bool => str_contains($l['what'], 'contract ends'));
        $this->assertSame(['Renew contract', '/hr/records/'.$worker->public_id.'?tab=employment&renew=1'], [$line()['action'] ?? null, $line()['href'] ?? null]);
        $this->travelTo(CarbonImmutable::parse('2027-03-07 09:00', $this->branch->timezone));
        $show()->assertInertia(fn (Assert $page) => $page->where('file.contractEnding', null));
        $this->travelTo(CarbonImmutable::parse('2027-05-07 09:00', $this->branch->timezone));
        $show()->assertInertia(fn (Assert $page) => $page->where('file.contractEnding.daysLeft', 0));

        // The next step is the new appointment letter, so the file opens on Letters.
        $this->period($hr, $worker, ['renewal' => true, 'type' => 'contract', 'starts_on' => '2027-05-08', 'ends_on' => '2028-05-07', 'end_reason' => 'contract_ended'])
            ->assertSessionHasNoErrors()->assertRedirect(route('hr.records.show', ['worker' => $worker->public_id, 'tab' => 'letters']));
        $show()->assertInertia(fn (Assert $page) => $page->where('file.contractEnding', null)->has('file.periods', 2)->where('file.periods.1.endsOn', '2027-05-07'));
        $this->assertNull($line());
        $this->get(route('hr.letters.index'))->assertInertia(fn (Assert $page) => $page
            ->where('letters.workers', fn ($all): bool => collect($all)->firstWhere('id', $worker->public_id)['nextStartsOn'] === '2027-05-08'));

        // Someone who resigned has a last day, not a contract to renew.
        $left = $this->workerFor($hr, $this->actor('ca'));
        $this->period($hr, $left, ['type' => 'contract', 'starts_on' => '2026-05-08', 'ends_on' => '2027-05-20', 'end_reason' => 'resigned'])->assertSessionHasNoErrors();
        $this->get(route('hr.records.show', $left->public_id))->assertInertia(fn (Assert $page) => $page->where('file.contractEnding', null));
    }

    public function test_probation_is_confirmed_or_extended_and_stays_on_the_list_until_someone_answers(): void
    {
        $hr = $this->actor('hr_manager');
        $ca = $this->actor('ca');
        $worker = $this->workerFor($hr, $ca);
        $at = fn (string $day) => $this->travelTo(CarbonImmutable::parse($day.' 09:00', $this->branch->timezone));
        $page = fn (string $path, mixed $value) => $this->get(route('hr.records.show', $worker->public_id))->assertInertia(fn (Assert $p) => $p->where($path, $value));
        $line = fn (): ?array => collect(app(HrPriorityActions::class)->for($hr, [], today($this->branch->timezone)->toDateString(), [], ['sops' => null, 'accountsToConfirm' => null]))
            ->first(fn (array $l): bool => str_contains($l['what'], 'probation'));
        $save = fn (array $input) => $this->put(route('hr.records.periods.update', [$worker->public_id, DB::table('hr_employment_periods')->where('worker_id', $worker->id)->value('public_id')]),
            [...$input, 'expected_lock_version' => DB::table('hr_employment_periods')->where('worker_id', $worker->id)->value('lock_version'), 'idempotency_key' => (string) Str::uuid()]);

        // Today is 8 Mar 2027; the reminder starts 14 days before the end.
        $this->period($hr, $worker, ['type' => 'permanent', 'starts_on' => '2027-01-01', 'probation_ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $page('file.probation.soon', false);
        $this->assertNull($line());
        $at('2027-03-17');
        $page('file.attention', ['Probation ends in 14 days']);
        $this->assertSame([$ca->name.': probation ends in 14 days', 'Confirm staff', '/hr/records/'.$worker->public_id.'?tab=employment&confirm=1'], [$line()['what'] ?? null, $line()['action'] ?? null, $line()['href'] ?? null]);

        // Extended: no edit reason, and the file stays on Employment.
        $save(['probation' => 'extend', 'probation_ends_on' => '2027-04-30'])->assertSessionHasNoErrors()->assertRedirect(route('hr.records.show', ['worker' => $worker->public_id, 'tab' => 'employment']));
        $this->assertNull($line());

        // Ended without an answer: still on the list.
        $at('2027-05-02');
        $page('file.attention', ['Probation ended, not confirmed']);
        $this->assertSame($ca->name.': probation ended, not confirmed', $line()['what'] ?? null);

        $save(['probation' => 'confirm', 'confirmed_on' => '2027-05-01'])->assertSessionHasNoErrors()->assertRedirect(route('hr.records.show', ['worker' => $worker->public_id, 'tab' => 'letters']));
        $page('file.probation', null);
        $page('file.worker.status', 'active');
        $this->assertNull($line());

        // Rule 3 holds: nobody confirms their own probation.
        $own = $this->workerFor($this->actor('director'), $hr);
        $this->period($this->actor('director'), $own, ['type' => 'permanent', 'starts_on' => '2027-03-01', 'probation_ends_on' => '2027-05-10'])->assertSessionHasNoErrors();
        $this->selectBranch($hr);
        $period = DB::table('hr_employment_periods')->where('worker_id', $own->id)->first();
        $this->put(route('hr.records.periods.update', [$own->public_id, $period?->public_id]), ['probation' => 'confirm', 'confirmed_on' => '2027-05-11', 'expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('records');
        $this->assertSame('Open file', $line()['action'] ?? null);
    }

    public function test_employment_periods_never_overlap_and_an_ended_period_changes_only_with_a_reason(): void
    {
        $hr = $this->actor('hr_manager');
        $worker = $this->workerFor($hr, $this->actor('ca'));
        $before = $this->untouched();

        $this->period($hr, $worker, ['type' => 'contract', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'])->assertSessionHasErrors(['end_reason' => 'Choose why the employment ended.']);
        $this->period($hr, $worker, ['type' => 'contract', 'starts_on' => '2026-01-01', 'probation_ends_on' => '2025-12-01'])->assertSessionHasErrors('probation_ends_on');
        $this->period($hr, $worker, ['type' => 'contract', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'end_reason' => 'other'])->assertSessionHasErrors(['note' => 'Add a short note for Other.']);
        $this->period($hr, $worker, ['type' => 'contract', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'end_reason' => 'contract_ended'])->assertSessionHasNoErrors();
        $this->period($hr, $worker, ['type' => 'permanent', 'starts_on' => '2026-12-01'])->assertSessionHasErrors(['starts_on' => 'This overlaps another employment period. End that one first.']);
        $this->period($hr, $worker, ['type' => 'permanent', 'starts_on' => '2027-01-01', 'probation_ends_on' => '2027-03-15'])->assertSessionHasNoErrors();
        $ended = DB::table('hr_employment_periods')->where('worker_id', $worker->id)->orderBy('starts_on')->first();
        $this->assertNotNull($ended);

        $this->selectBranch($hr);
        $update = fn (array $input) => $this->put(route('hr.records.periods.update', [$worker->public_id, $ended->public_id]),
            [...$input, 'expected_lock_version' => DB::table('hr_employment_periods')->where('id', $ended->id)->value('lock_version'), 'idempotency_key' => (string) Str::uuid()]);
        $update(['ends_on' => '2026-11-30'])->assertSessionHasErrors(['edit_reason' => 'Choose why this is being changed.']);
        $update(['ends_on' => '2027-01-15', 'edit_reason' => 'wrong_date'])->assertSessionHasErrors('starts_on');
        $update(['ends_on' => '2026-11-30', 'edit_reason' => 'wrong_date'])->assertSessionHasNoErrors();
        $this->assertSame(['ends_on'], json_decode((string) DB::table('hr_record_changes')->where('area', 'employment')->orderByDesc('id')->value('fields'), true));
        $this->assertSame('wrong_date', DB::table('hr_record_changes')->orderByDesc('id')->value('reason_code'));

        $this->get(route('hr.records.show', $worker->public_id))->assertInertia(fn (Assert $page) => $page->where('file.worker.status', 'probation')
            ->where('file.worker.probationEndsOn', '2027-03-15')->where('file.attention', ['Probation ends in 7 days'])->has('file.periods', 2));
        $this->assertRefused('23P01', fn () => DB::table('hr_employment_periods')->where('id', $ended->id)->update(['ends_on' => '2027-02-01']));
        $this->assertRefused('P0001', fn () => DB::table('hr_employment_periods')->where('id', $ended->id)->delete());
        $this->assertRefused('P0001', fn () => DB::table('hr_record_changes')->delete());
        $this->assertSame($before, $this->untouched());
    }

    public function test_identity_numbers_are_encrypted_masked_unique_and_shown_only_with_an_audit_row(): void
    {
        $hr = $this->actor('hr_manager');
        $workerA = $this->workerFor($hr, $this->actor('ca'));
        $workerB = $this->workerFor($hr, $this->actor('ca'));

        $this->personal($hr, $workerA, ['identity_kind' => 'ic', 'identity_number' => '9001'])->assertSessionHasErrors(['identity_number' => 'Enter the 12-digit IC number.']);
        $this->personal($hr, $workerA, ['identity_kind' => 'passport', 'identity_number' => 'A1234567', 'passport_country' => 'Malaysia'])->assertSessionHasErrors('passport_country');
        $this->personal($hr, $workerA, ['legal_name' => 'Synthetic Legal Name', 'identity_kind' => 'ic', 'identity_number' => '900101-14-5678',
            'date_of_birth' => '1990-01-01', 'personal_phone' => '+60 12-111 2222', 'address' => ['line1' => '1 Jalan Sintetik', 'city' => 'Cheras', 'postcode' => '56000']])->assertSessionHasNoErrors();
        $this->personal($hr, $workerB, ['identity_kind' => 'ic', 'identity_number' => self::IC], 0)->assertSessionHasErrors(['identity_number' => 'Another staff file already has this identity number.']);
        $this->personal($hr, $workerA, ['legal_name' => 'Other'], 0)->assertSessionHasErrors(['records' => 'This was changed by someone else. Reload to see the latest version.']);

        // A refused save never flashes the values back into the session (Suresh, S1).
        $this->personal($hr, $workerB, ['identity_kind' => 'ic', 'identity_number' => self::IC, 'legal_name' => 'Synthetic Flash Name', 'personal_phone' => '0129998888'], 0)
            ->assertSessionHasErrors('identity_number');
        $this->assertSame(['expected_lock_version'], array_keys((array) session('_old_input')));
        // The retry hash is keyed, so a plain digest of the request does not match it (Suresh, B1).
        $parts = [$hr->id, 'records_personal', $workerA->public_id, json_encode(['identity' => ['kind' => 'ic', 'number' => self::IC, 'country' => null]])];
        $this->assertNotSame(hash('sha256', (string) json_encode($parts)), app(RecordSupport::class)->hash($parts));
        $this->assertSame(hash_hmac('sha256', (string) json_encode($parts), 'kpone-hr-retry|'.config('app.key')), app(RecordSupport::class)->hash($parts));
        $this->assertStringNotContainsString(self::IC, (string) json_encode(DB::table('hr_record_retries')->get()->toArray()));
        $raw = (array) DB::table('hr_personal_details')->where('worker_id', $workerA->id)->first();
        foreach ([self::IC, 'Synthetic Legal Name', '1990-01-01', '1 Jalan Sintetik', '60121112222'] as $plain) {
            $this->assertStringNotContainsString($plain, (string) json_encode($raw));
        }
        $this->assertSame('5678', $raw['identity_last4']);
        $this->assertNoValuesInEvidence([self::IC, 'Synthetic Legal Name', '1990-01-01', 'Jalan Sintetik', '60121112222']);

        $this->selectBranch($hr);
        $this->get(route('hr.records.show', [$workerA->public_id, 'tab' => 'personal']))->assertInertia(fn (Assert $page) => $page
            ->where('file.personal.identity.mask', 'IC •••• •••• 5678')->where('file.personal.legalName', true)->where('file.personal.address', true));
        $page = $this->get(route('hr.records.show', [$workerA->public_id, 'tab' => 'personal']))->getContent();
        $this->assertStringNotContainsString(self::IC, (string) $page);
        $this->assertStringNotContainsString('Synthetic Legal Name', (string) $page);

        $audits = DB::table('audit_logs')->where('event', 'hr.records.value_shown')->count();
        $this->postJson(route('hr.records.show-value', $workerA->public_id), ['field' => 'identity'])->assertOk()->assertJsonPath('value', self::IC);
        $this->assertStringContainsString('no-store', (string) $this->postJson(route('hr.records.show-value', $workerA->public_id), ['field' => 'identity'])->headers->get('Cache-Control'));
        $this->postJson(route('hr.records.show-value', $workerA->public_id), ['field' => 'address'])->assertJsonPath('value', '1 Jalan Sintetik, Cheras, 56000');
        $this->postJson(route('hr.records.show-value', $workerB->public_id), ['field' => 'identity'])->assertStatus(422);
        $this->assertSame($audits + 3, DB::table('audit_logs')->where('event', 'hr.records.value_shown')->count());
        $this->assertSame(['field' => 'identity'], array_intersect_key(json_decode((string) DB::table('audit_logs')->where('event', 'hr.records.value_shown')->orderBy('id')->value('metadata'), true), ['field' => 1]));
    }

    public function test_bank_details_need_two_people_and_the_confirmed_account_stays_until_then(): void
    {
        $director = $this->actor('director');
        $hr = $this->actor('hr_manager');
        $ca = $this->actor('ca');
        $worker = $this->workerFor($hr, $ca);

        $this->bank($hr, $worker, ['account' => '12'])->assertSessionHasErrors('account');
        $this->bank($hr, $worker, [])->assertSessionHasNoErrors();
        $first = BankDetail::query()->where('worker_id', $worker->id)->firstOrFail();
        $this->assertSame('waiting', $first->status);
        $this->bank($director, $worker, ['account' => '5555 6666 7777'])->assertSessionHasErrors(['bank' => 'A bank change is already waiting. Confirm, reject or withdraw it first.']);
        $this->decideBank($hr, $worker, $first, 'confirm')->assertSessionHasErrors(['records' => 'Someone else confirms this. You entered it.']);
        $this->decideBank($director, $worker, $first, 'reject')->assertSessionHasErrors(['reason' => 'Choose why it is rejected.']);
        $this->decideBank($director, $worker, $first, 'confirm', null, false)->assertSessionHasErrors(['bank' => 'Show the new account number to check it before you confirm.']);
        $this->decideBank($director, $worker, $first, 'confirm')->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $first->fresh()?->status);

        $this->bank($director, $worker, ['bank_name' => 'Synthetic Bank Two', 'account' => '5555-6666-7777'])->assertSessionHasNoErrors();
        $second = BankDetail::query()->where('worker_id', $worker->id)->where('status', 'waiting')->firstOrFail();
        $this->selectBranch($director);
        $this->get(route('hr.records.show', [$worker->public_id, 'tab' => 'bank']))->assertInertia(fn (Assert $page) => $page
            ->where('file.bank.confirmed.mask', 'Account •••• 3456')->where('file.bank.waiting.mask', 'Account •••• 7777')->where('file.bank.waiting.enteredByMe', true)
            ->where('file.attention', ['Bank change waiting']));
        $this->decideBank($director, $worker, $second, 'confirm')->assertSessionHasErrors(['records' => 'Someone else confirms this. You entered it.']);
        $this->decideBank($hr, $worker, $second, 'reject', 'wrong_account')->assertSessionHasNoErrors();
        $this->assertSame(['confirmed', 'rejected'], BankDetail::query()->where('worker_id', $worker->id)->orderBy('id')->pluck('status')->all());

        $this->bank($director, $worker, ['account' => '5555666677770'])->assertSessionHasNoErrors();
        $third = BankDetail::query()->where('worker_id', $worker->id)->where('status', 'waiting')->firstOrFail();
        $this->selectBranch($hr);
        $this->post(route('hr.records.bank.withdraw', [$worker->public_id, $third->public_id]), ['expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors(['records' => 'Only the person who entered this change may withdraw it.']);
        $this->decideBank($hr, $worker, $third, 'confirm')->assertSessionHasNoErrors();
        $this->assertSame(['replaced', 'rejected', 'confirmed'], BankDetail::query()->where('worker_id', $worker->id)->orderBy('id')->pluck('status')->all());
        $this->assertNoValuesInEvidence(['123456789012', '5555666677770', 'Synthetic Bank']);

        // PostgreSQL: the decider is never the person who entered it nor the worker; decided rows never move back.
        $fourth = $this->insertBank($worker, $hr);
        $this->assertRefused('23514', fn () => DB::table('hr_bank_details')->where('id', $fourth)->update(['status' => 'rejected', 'decided_by_user_id' => $hr->id, 'decided_at' => now(), 'decision_reason' => 'other']));
        $this->assertRefused('23514', fn () => DB::table('hr_bank_details')->where('id', $fourth)->update(['status' => 'rejected', 'decided_by_user_id' => $ca->id, 'decided_at' => now(), 'decision_reason' => 'other']));
        $this->assertRefused('P0001', fn () => DB::table('hr_bank_details')->where('id', $first->id)->update(['status' => 'confirmed']));
        $this->assertRefused('P0001', fn () => DB::table('hr_bank_details')->where('id', $third->id)->update(['account_last4' => '0000']));
        $this->assertRefused('23514', fn () => DB::table('hr_bank_details')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $worker->organisation_id, 'worker_id' => $worker->id,
            'bank_name_encrypted' => 'x', 'holder_encrypted' => 'x', 'account_encrypted' => 'x', 'account_last4' => '1234', 'status' => 'confirmed', 'entered_by_user_id' => $hr->id,
            'decided_by_user_id' => $director->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now()]));
    }

    public function test_staff_see_their_own_values_edit_their_contact_and_ask_for_corrections(): void
    {
        $director = $this->actor('director');
        $hr = $this->actor('hr_manager');
        $ca = $this->actor('ca');
        $worker = $this->workerFor($hr, $ca);
        $this->personal($hr, $worker, ['legal_name' => 'Synthetic Old Name', 'identity_kind' => 'ic', 'identity_number' => self::IC, 'nationality' => 'Malaysian'])->assertSessionHasNoErrors();

        $this->selectBranch($ca);
        $this->get(route('hr.records.index'))->assertInertia(fn (Assert $page) => $page->where('records.my.hasFile', true)
            ->where('records.my.personal.legalName', 'Synthetic Old Name')->where('records.my.personal.identity.number', self::IC)->where('records.my.personal.personalPhone', null));
        $lock = (int) PersonalDetails::query()->where('worker_id', $worker->id)->value('lock_version');
        $this->put(route('hr.records.my.contact'), ['legal_name' => 'Sneaky', 'personal_phone' => '0123334444', 'expected_lock_version' => $lock, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $details = PersonalDetails::query()->where('worker_id', $worker->id)->firstOrFail();
        $this->assertSame('Synthetic Old Name', $details->legal_name_encrypted); // legal name is never self-edited
        $this->assertSame('0123334444', $details->personal_phone_encrypted);

        $ask = fn (array $input) => $this->post(route('hr.records.my.corrections.store'), [...$input, 'idempotency_key' => (string) Str::uuid()]);
        $ask(['kind' => 'legal_name', 'value' => 'Synthetic New Name'])->assertSessionHasErrors(['reason' => 'Choose a reason.']);
        $ask(['kind' => 'legal_name', 'value' => 'Synthetic New Name', 'reason' => 'other'])->assertSessionHasErrors(['note' => 'Add a short note for Other.']);
        $ask(['kind' => 'legal_name', 'value' => 'Synthetic New Name', 'reason' => 'changed'])->assertSessionHasNoErrors();
        $ask(['kind' => 'legal_name', 'value' => 'Again', 'reason' => 'changed'])->assertSessionHasErrors('kind');
        $ask(['kind' => 'bank', 'bank_name' => 'Synthetic Bank', 'holder' => 'Synthetic Holder', 'account' => '99887766554', 'reason' => 'changed'])->assertSessionHasNoErrors();
        $ask(['kind' => 'nationality', 'value' => 'Singaporean', 'reason' => 'wrong'])->assertSessionHasNoErrors();
        $this->assertNoValuesInEvidence(['Synthetic New Name', '99887766554', 'Singaporean']);

        $corrections = DB::table('hr_record_corrections')->where('worker_id', $worker->id)->orderBy('id')->get();
        $this->post(route('hr.records.corrections.decide', [$worker->public_id, $corrections[0]->public_id, 'apply']), ['expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->selectBranch($ca);
        $this->post(route('hr.records.my.corrections.withdraw', $corrections[2]->public_id), ['expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect(route('hr.records.index', ['tab' => 'my']));

        $this->selectBranch($hr);
        $this->get(route('hr.records.show', [$worker->public_id, 'tab' => 'personal']))->assertInertia(fn (Assert $page) => $page->has('file.corrections', 2)
            ->where('file.corrections.1.recorded', 'Not given')->where('file.corrections.1.new', 'Synthetic Bank •••• 6554')
            ->where('file.attention', ['Correction waiting']));
        $this->postJson(route('hr.records.show-value', $worker->public_id), ['field' => 'correction', 'correction_id' => $corrections[0]->public_id])->assertJsonPath('value', 'Synthetic New Name');
        $decide = fn (User $actor, int $i, string $decision, array $input = []) => $this->actingAs($actor)->post(route('hr.records.corrections.decide', [$worker->public_id, $corrections[$i]->public_id, $decision]),
            [...$input, 'expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()]);
        $decide($hr, 0, 'reject')->assertSessionHasErrors('reason');
        $decide($hr, 0, 'apply')->assertSessionHasNoErrors();
        $this->assertSame('Synthetic New Name', PersonalDetails::query()->where('worker_id', $worker->id)->value('legal_name_encrypted'));
        // An applied bank correction becomes a waiting change entered by the applier, so a third person confirms it.
        $decide($hr, 1, 'apply')->assertSessionHasNoErrors();
        $bank = BankDetail::query()->where('worker_id', $worker->id)->firstOrFail();
        $this->assertSame(['waiting', $hr->id], [$bank->status, $bank->entered_by_user_id]);
        $this->decideBank($hr, $worker, $bank, 'confirm')->assertSessionHasErrors(['records' => 'Someone else confirms this. You entered it.']);
        $this->decideBank($director, $worker, $bank, 'confirm')->assertSessionHasNoErrors();
        $this->assertSame(['applied', 'applied', 'withdrawn'], DB::table('hr_record_corrections')->where('worker_id', $worker->id)->orderBy('id')->pluck('status')->all());
        $this->assertRefused('P0001', fn () => DB::table('hr_record_corrections')->where('id', $corrections[0]->id)->update(['status' => 'rejected', 'decision_reason' => 'other']));

        $this->selectBranch($ca);
        $this->get(route('hr.records.index'))->assertInertia(fn (Assert $page) => $page->where('records.my.bank.account', '99887766554')
            ->where('records.my.corrections.0.status', 'withdrawn')->where('records.my.personal.legalName', 'Synthetic New Name'));
    }

    public function test_retries_replay_and_another_organisations_ids_are_not_found(): void
    {
        $hr = $this->actor('hr_manager');
        $worker = $this->workerFor($hr, $this->actor('ca'));
        $key = (string) Str::uuid();
        $this->bank($hr, $worker, [], $key)->assertSessionHasNoErrors();
        $this->bank($hr, $worker, [], $key)->assertSessionHasNoErrors();
        $this->assertSame(1, BankDetail::query()->where('worker_id', $worker->id)->count());
        $this->bank($hr, $worker, ['account' => '111122223333'], $key)->assertSessionHasErrors(['records' => 'This request was already used for a different change. Reload and try again.']);
        $this->selectBranch($hr);
        $this->post(route('hr.records.periods.store', (string) Str::uuid()), ['type' => 'permanent', 'starts_on' => '2026-01-01', 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
        $this->get(route('hr.records.show', (string) Str::uuid()))->assertNotFound();
        $this->post(route('hr.records.bank.decide', [$worker->public_id, (string) Str::uuid(), 'confirm']), ['expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
    }

    public function test_a_failed_audit_releases_nothing_and_other_organisations_and_lists_never_carry_values(): void
    {
        $hr = $this->actor('hr_manager');
        $ca = $this->actor('ca');
        $worker = $this->workerFor($hr, $ca);
        $this->personal($hr, $worker, ['identity_kind' => 'ic', 'identity_number' => self::IC, 'legal_name' => 'Synthetic Legal Name'])->assertSessionHasNoErrors();

        // The Staff files list and My HR details of someone else never carry the values.
        $this->selectBranch($hr);
        $list = (string) $this->get(route('hr.records.index', ['tab' => 'files']))->getContent();
        $this->assertStringNotContainsString(self::IC, $list);
        $this->assertStringNotContainsString('Synthetic Legal Name', $list);
        $this->assertStringNotContainsString(self::IC, (string) $this->get(route('hr.records.index', ['tab' => 'my']))->getContent());

        // A real worker in another organisation is not found by any route.
        $other = $this->otherOrganisationWorker();
        $this->get(route('hr.records.show', $other->public_id))->assertNotFound();
        $this->postJson(route('hr.records.show-value', $other->public_id), ['field' => 'identity'])->assertNotFound();
        $this->post(route('hr.records.periods.store', $other->public_id), ['type' => 'permanent', 'starts_on' => '2026-01-01', 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
        $this->post(route('hr.records.bank.store', $other->public_id), ['bank_name' => 'Synthetic Bank', 'holder' => 'Synthetic Holder', 'account' => '123456', 'idempotency_key' => (string) Str::uuid()])->assertNotFound();

        // If the audit row cannot be written, Show releases nothing (HR-PLAN 11.3 rule 7).
        $this->mock(AuditRecorder::class, fn ($mock) => $mock->shouldReceive('record')->andThrow(new RuntimeException('audit unavailable')));
        $response = $this->postJson(route('hr.records.show-value', $worker->public_id), ['field' => 'identity']);
        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringNotContainsString(self::IC, (string) $response->getContent());
    }

    private function otherOrganisationWorker(): Worker
    {
        $org = new Organisation;
        $org->forceFill(['code' => 'HR_OTHER_'.Str::upper(Str::random(6)), 'name' => 'Synthetic Other Organisation', 'is_active' => true])->save();
        $user = new User;
        $user->forceFill(['organisation_id' => $org->id, 'name' => 'Synthetic Other User', 'email' => 'other.'.Str::lower(Str::random(8)).'@kpone.test', 'is_active' => true])->save();
        $worker = new Worker;
        $worker->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $org->id, 'user_id' => $user->id, 'kind' => 'staff', 'created_by_user_id' => $user->id])->save();

        return $worker;
    }

    private function open(User $actor, User $subject, ?string $key = null): TestResponse
    {
        $this->selectBranch($actor);

        return $this->post(route('hr.records.files.store'), ['user_id' => $subject->id, 'idempotency_key' => $key ?? (string) Str::uuid()]);
    }

    private function workerFor(User $manager, User $subject): Worker
    {
        $this->open($manager, $subject)->assertSessionHasNoErrors();

        return Worker::query()->where('user_id', $subject->id)->firstOrFail();
    }

    /** @param array<string, mixed> $input */
    private function period(User $actor, Worker $worker, array $input): TestResponse
    {
        $this->selectBranch($actor);

        return $this->post(route('hr.records.periods.store', $worker->public_id), [...$input, 'idempotency_key' => (string) Str::uuid()]);
    }

    /** @param array<string, mixed> $input */
    private function personal(User $actor, Worker $worker, array $input, ?int $lock = null): TestResponse
    {
        $this->selectBranch($actor);
        $lock ??= (int) (PersonalDetails::query()->where('worker_id', $worker->id)->value('lock_version') ?? 0);

        return $this->put(route('hr.records.personal', $worker->public_id), [...$input, 'expected_lock_version' => $lock, 'idempotency_key' => (string) Str::uuid()]);
    }

    /** @param array<string, mixed> $input */
    private function bank(User $actor, Worker $worker, array $input, ?string $key = null): TestResponse
    {
        $this->selectBranch($actor);

        return $this->post(route('hr.records.bank.store', $worker->public_id), [...['bank_name' => 'Synthetic Bank', 'holder' => 'Synthetic Holder', 'account' => '1234 5678 9012 3456'],
            ...$input, 'idempotency_key' => $key ?? (string) Str::uuid()]);
    }

    private function decideBank(User $actor, Worker $worker, BankDetail $bank, string $decision, ?string $reason = null, bool $show = true): TestResponse
    {
        $this->selectBranch($actor);
        if ($decision === 'confirm' && $show) {
            $this->postJson(route('hr.records.show-value', $worker->public_id), ['field' => 'bank_account', 'bank_id' => $bank->public_id]);
        }

        return $this->post(route('hr.records.bank.decide', [$worker->public_id, $bank->public_id, $decision]), ['reason' => $reason,
            'expected_lock_version' => (int) DB::table('hr_bank_details')->where('id', $bank->id)->value('lock_version'), 'idempotency_key' => (string) Str::uuid()]);
    }

    private function insertBank(Worker $worker, User $enteredBy): int
    {
        return (int) DB::table('hr_bank_details')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $worker->organisation_id, 'worker_id' => $worker->id,
            'bank_name_encrypted' => 'x', 'holder_encrypted' => 'x', 'account_encrypted' => 'x', 'account_last4' => '1234', 'status' => 'waiting', 'entered_by_user_id' => $enteredBy->id,
            'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param list<string> $values */
    private function assertNoValuesInEvidence(array $values): void
    {
        $evidence = json_encode([DB::table('audit_logs')->where('event', 'like', 'hr.records.%')->get()->toArray(), DB::table('hr_record_changes')->get()->toArray()]);
        foreach ($values as $value) {
            $this->assertStringNotContainsString($value, (string) $evidence);
        }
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

    /** @return array<string, mixed> */
    private function untouched(): array
    {
        return json_decode((string) json_encode([
            'users' => DB::table('users')->orderBy('id')->get(['id', 'is_active', 'organisation_id', 'name'])->toArray(),
            'roles' => DB::table('model_has_roles')->orderBy('model_id')->orderBy('role_id')->get()->toArray(),
            'profiles' => DB::table('staff_profiles')->orderBy('id')->get()->toArray(),
            'assignments' => DB::table('staff_branch_assignments')->orderBy('id')->get()->toArray(),
            'shifts' => DB::table('hr_roster_shifts')->count(),
            'visits' => DB::table('visits')->count(),
        ]), true);
    }
}
