<?php

namespace Tests\Feature\Clinical;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\PermissionCatalogue;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Documents\MedicalCertificateDirectory;
use App\Domain\Clinical\Documents\MedicalCertificateService;
use App\Domain\Clinical\Models\ConsultationCheckout;
use App\Domain\Clinical\Services\CompleteConsultationService;
use App\Domain\Clinical\Services\ReopenConsultationCheckoutService;
use App\Domain\Identity\Services\ClinicianCredentialService;
use App\Domain\Organisation\BusinessDetails\BusinessDetailAsset;
use App\Domain\Organisation\BusinessDetails\BusinessDetailsService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Models\PaymentMethod;
use App\Domain\Visit\Billing\Services\BillingBuilderService;
use App\Domain\Visit\Billing\Services\PaymentService;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Billing\BillingTestCase;
use Tests\Support\SyntheticVisitCompletion;

class MedicalCertificateTest extends BillingTestCase
{
    private function verified(User $doctor): void
    {
        $director = $this->actor('director');
        $this->selectBranch($director);
        app(ClinicianCredentialService::class)->save($director, $doctor->id, ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'idempotency_key' => (string) Str::uuid(), 'professional_name' => 'Synthetic MC Doctor', 'mmc_number' => (string) (100000 + $doctor->id), 'verified' => true]);
        $this->selectBranch($doctor);
    }

    private function command(array $overrides = []): array
    {
        return ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'idempotency_key' => (string) Str::uuid(), 'action' => 'issue', 'language' => 'en', 'start_date' => now()->setTimezone($this->branch->timezone)->toDateString(), 'end_date' => now()->setTimezone($this->branch->timezone)->toDateString(), ...$overrides];
    }

    private function act(User $doctor, Visit $visit, array $command): int
    {
        return app(MedicalCertificateService::class)->act($doctor, $visit, $command);
    }

    private function evidence(): array
    {
        $tables = ['visits', 'clinical_encounters', 'queue_entries'];
        foreach (DB::select("SELECT tablename FROM pg_tables WHERE schemaname='public' AND (tablename LIKE '%invoice%' OR tablename LIKE '%payment%' OR tablename LIKE '%claim%' OR tablename LIKE '%responsib%' OR tablename LIKE '%receiv%' OR tablename LIKE '%adjustment%' OR tablename LIKE '%checkout%') ORDER BY tablename") as $row) {
            $tables[] = $row->tablename;
        }
        $result = [];
        foreach (array_unique($tables) as $table) {
            $result[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }

        return $result;
    }

    public function test_issue_replace_void_are_append_only_and_leave_every_source_and_financial_fact_identical(): void
    {
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $encounter = $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $before = $this->evidence();
        $command = $this->command();
        $first = $this->act($doctor, $visit, $command);
        $this->assertSame($before, $this->evidence());
        $this->assertSame($first, $this->act($doctor, $visit, $command));
        $this->assertSame(1, DB::table('mc_number_counters')->sole()->last_number);
        $raw = DB::table('medical_certificates')->find($first);
        $this->assertMatchesRegularExpression('~^MC/KP/CHR/[0-9]{4}/000001$~', $raw->number);
        $this->assertStringNotContainsString('Synthetic MC Doctor', $raw->encrypted_snapshot);
        $snapshot = json_decode(Crypt::decryptString($raw->encrypted_snapshot), true);
        $this->assertSame('pre-signature', $snapshot['evidence']);
        $this->assertSame(3, $snapshot['templateRevision']);
        $this->assertTrue($snapshot['productionApproved']);
        $this->assertNull($snapshot['reason']);
        $this->assertStringNotContainsString('Synthetic diagnosis', $snapshot['html']);
        $this->assertStringContainsString('Synthetic MC Doctor (MMC No: ', $snapshot['html']);
        $replacement = $this->act($doctor, $visit, $this->command(['action' => 'replace', 'document_id' => $first, 'lock_version' => 1, 'change_reason' => 'dates_corrected', 'end_date' => now()->addDay()->setTimezone($this->branch->timezone)->toDateString()]));
        $this->assertSame($before, $this->evidence());
        $this->assertSame($raw->encrypted_snapshot, DB::table('medical_certificates')->find($first)->encrypted_snapshot);
        $this->act($doctor, $visit, $this->command(['action' => 'void', 'document_id' => $replacement, 'lock_version' => 2, 'change_reason' => 'entered_in_error']));
        $this->assertSame($before, $this->evidence());
        $history = app(MedicalCertificateDirectory::class)->history($doctor, $visit);
        $this->assertSame(['void', 'replaced'], array_column($history['documents'], 'status'));
        $this->assertSame(3, $history['lockVersion']);
        $this->assertFalse($history['canFirstIssue']);
        $this->assertFalse($history['documents'][0]['canCorrect']);
        $this->assertSame($this->branch->timezone, $history['branchTimezone']);
        $this->assertStringEndsWith('+00:00', $history['documents'][0]['issuedAt']);
        $this->assertSame(2, DB::table('mc_number_counters')->sole()->last_number);
        foreach (AuditLog::query()->where('event', 'like', 'medical_certificate.%')->get() as $audit) {
            $this->assertEqualsCanonicalizing(['document_id', 'replaces_id', 'control_version', 'fields'], array_keys($audit->metadata));
            $json = json_encode($audit->metadata);
            $this->assertStringNotContainsString('Synthetic', $json);
            $this->assertStringNotContainsString($raw->number, $json);
        }
        $this->assertSame(1, $encounter->refresh()->lock_version);
    }

    public function test_the_consultation_carries_only_the_current_mc_and_only_for_a_viewer_who_may_print_it(): void
    {
        // Page review 20 (owner, 8 Dec 2026): "Print MC" on the consultation's Documents tab.
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $page = fn () => $this->actingAs($doctor)->get("/visits/{$visit->visit_number}/encounter")->assertOk();
        $page()->assertInertia(fn (Assert $p) => $p->where('clinical.visit.currentMedicalCertificate', null));

        $first = $this->act($doctor, $visit, $this->command());
        $page()->assertInertia(fn (Assert $p) => $p->where('clinical.visit.currentMedicalCertificate', ['id' => $first, 'number' => DB::table('medical_certificates')->find($first)->number]));

        $replacement = $this->act($doctor, $visit, $this->command(['action' => 'replace', 'document_id' => $first, 'lock_version' => 1, 'change_reason' => 'dates_corrected']));
        $page()->assertInertia(fn (Assert $p) => $p->where('clinical.visit.currentMedicalCertificate.id', $replacement));

        Role::findByName('resident_doctor')->revokePermissionTo('medical_certificates.print.branch');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $doctor->refresh();
        $page()->assertInertia(fn (Assert $p) => $p->where('clinical.visit.currentMedicalCertificate', null));

        Role::findByName('resident_doctor')->givePermissionTo('medical_certificates.print.branch');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $doctor->refresh();
        $this->act($doctor, $visit, $this->command(['action' => 'void', 'document_id' => $replacement, 'lock_version' => 2, 'change_reason' => 'entered_in_error']));
        $page()->assertInertia(fn (Assert $p) => $p->where('clinical.visit.currentMedicalCertificate', null));
    }

    public function test_the_consultation_documents_tab_loads_each_history_on_request_and_an_mc_issued_there_returns_to_the_consultation(): void
    {
        // Page review 20 (owner, 8 Dec 2026, build A): the MC and letters are issued inside the consultation.
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $this->actingAs($doctor)->get(route('encounters.show', $visit))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->missing('certificates')->missing('referrals')->missing('attendance')
            ->reloadOnly('certificates', fn (Assert $r) => $r->where('certificates.canFirstIssue', true)->where('certificates.documents', []))
            ->reloadOnly('referrals', fn (Assert $r) => $r->where('referrals.canIssue', true)->where('referrals.documents', []))
            ->reloadOnly('attendance', fn (Assert $r) => $r->where('attendance.canIssue', true)->where('attendance.documents', [])));

        $this->post(route('medical-certificates.store', $visit), $this->command(), ['X-Return-To' => 'consultation'])->assertRedirect(route('encounters.show', $visit));
        $first = (int) DB::table('medical_certificates')->where('visit_id', $visit->id)->value('id');
        $this->post(route('medical-certificates.store', $visit), $this->command(['action' => 'replace', 'document_id' => $first, 'lock_version' => 1, 'change_reason' => 'dates_corrected']))
            ->assertRedirect(route('medical-certificates.index', $visit));
        $this->assertSame(2, DB::table('medical_certificates')->where('visit_id', $visit->id)->count());
    }

    public function test_the_visit_history_shows_the_newest_mc_with_its_days_and_audits_each_open(): void
    {
        // Page review 25 (owner, 8 Dec 2026): the MC's days and dates on Visit history, each open audited as an MC view.
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $today = now()->setTimezone($this->branch->timezone);
        $first = $this->act($doctor, $visit, $this->command(['end_date' => $today->addDay()->toDateString()]));
        $visit = SyntheticVisitCompletion::complete($visit);
        $number = DB::table('medical_certificates')->find($first)->number;
        $views = fn (): int => AuditLog::query()->where('event', 'medical_certificate.viewed')->count();

        $this->selectBranch($ca);
        $before = $views();
        $this->actingAs($ca)->get(route('visits.history', $visit))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('history.medicalCertificate', [
                'number' => $number,
                'status' => 'current',
                'days' => 2,
                'startDate' => $today->toDateString(),
                'endDate' => $today->addDay()->toDateString(),
                'printUrl' => route('medical-certificates.show', [$visit, $first]).'?print=1',
                'listUrl' => route('medical-certificates.index', $visit),
            ]));
        $this->assertSame($before + 1, $views());

        // The attending doctor sees it through view.own; a void MC still shows, without a print link.
        $this->selectBranch($doctor);
        $this->act($doctor, $visit, $this->command(['action' => 'void', 'document_id' => $first, 'lock_version' => 1, 'change_reason' => 'entered_in_error']));
        $this->actingAs($doctor)->get(route('visits.history', $visit))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('history.medicalCertificate.status', 'void')
                ->where('history.medicalCertificate.printUrl', null));

        // Without an MC view permission nothing is opened and nothing is audited.
        $director = $this->actor('director');
        $this->selectBranch($director);
        $before = $views();
        $this->actingAs($director)->get(route('visits.history', $visit))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('history.medicalCertificate', null));
        $this->assertSame($before, $views());
    }

    public function test_exact_role_matrix_and_print_access_are_permission_based_and_branch_scoped(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $id = $this->act($doctor, $visit, $this->command());
        foreach (array_keys(PermissionCatalogue::roles()) as $role) {
            $actor = $role === 'resident_doctor' ? $doctor : $this->actor($role);
            $this->selectBranch($actor);
            $allowed = in_array($role, ['resident_doctor', 'ca', 'ca_supervisor', 'medical_assistant'], true);
            $this->get("/visits/{$visit->visit_number}/medical-certificates")->assertStatus($allowed ? 200 : 403);
            $response = $this->get("/visits/{$visit->visit_number}/medical-certificates/{$id}?print=1");
            $response->assertStatus($allowed ? 200 : 403);
            $this->assertSame($role === 'resident_doctor', $actor->can('medical_certificates.issue.own'));
            if ($allowed) {
                $response->assertDontSee('DRAFT WORDING')->assertSee('COPY')->assertSee('Pre-signature');
                $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            }
        }
        $other = $this->actor('resident_doctor');
        $this->selectBranch($other);
        $this->get("/visits/{$visit->visit_number}/medical-certificates")->assertNotFound();
        $this->get("/visits/{$visit->visit_number}/medical-certificates/{$id}")->assertNotFound();
        // Direct permission remains authoritative; a role name never grants issuance by itself.
        $ca = $this->actor('ca');
        $ca->revokePermissionTo('medical_certificates.issue.own');
        $this->selectBranch($ca);
        $this->post("/visits/{$visit->visit_number}/medical-certificates", $this->command())->assertForbidden();
    }

    public function test_missing_credentials_hold_and_checkout_block_first_issue_without_allocating_a_number(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $encounter = $this->startEncounter($doctor, $visit, $queue);
        try {
            $this->act($doctor, $visit, $this->command());
            $this->fail('Missing credentials accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('certificate', $e->errors());
        }
        $this->assertSame(0, DB::table('mc_controls')->count());
        $this->verified($doctor);
        $this->holdEncounter($doctor, $visit, $queue, $encounter);
        try {
            $this->act($doctor, $visit, $this->command());
            $this->fail('Held issue accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('certificate', $e->errors());
        }
        $this->assertSame(0, DB::table('medical_certificates')->count());
        $this->assertSame(0, DB::table('mc_number_counters')->count());
    }

    public function test_payload_conflicts_stale_versions_duration_and_reason_consent_are_refused(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $command = $this->command();
        $id = $this->act($doctor, $visit, $command);
        $overlongEnd = CarbonImmutable::parse($command['start_date'], $this->branch->timezone)->addDays(30);
        $this->assertSame(31, (int) CarbonImmutable::parse($command['start_date'], $this->branch->timezone)->diffInDays($overlongEnd) + 1);
        foreach ([
            [...$command, 'language' => 'bm'],
            $this->command(['action' => 'replace', 'document_id' => $id, 'lock_version' => 0, 'change_reason' => 'details_corrected']),
            $this->command(['action' => 'replace', 'document_id' => $id, 'lock_version' => 1, 'change_reason' => 'dates_corrected', 'end_date' => $overlongEnd->toDateString()]),
            $this->command(['reason' => 'Synthetic sensitive reason', 'reason_consent' => false]),
            $this->command(['reason' => '<script>alert(1)</script>', 'reason_consent' => true]),
        ] as $invalid) {
            try {
                $this->act($doctor, $visit, $invalid);
                $this->fail('Invalid MC accepted');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $this->assertSame(1, DB::table('medical_certificates')->count());
        $this->assertSame(1, DB::table('mc_number_counters')->sole()->last_number);
    }

    public function test_snapshot_is_independent_of_live_patient_credentials_letterhead_and_template_renderer(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $id = $this->act($doctor, $visit, $this->command(['reason' => 'Synthetic consented reason', 'reason_consent' => true]));
        $directory = app(MedicalCertificateDirectory::class);
        $original = $directory->snapshot($doctor, $visit, $id);
        $this->assertTrue($original['snapshot']['reasonConsent']);
        $visit->patient->forceFill(['full_name' => 'Synthetic Later Patient Name', 'lock_version' => $visit->patient->lock_version + 1])->save();
        $doctor->forceFill(['name' => 'Synthetic Later Account Name'])->save();
        $this->branch->forceFill(['name' => 'Synthetic Later Branch'])->save();
        $this->assertSame($original, $directory->snapshot($doctor, $visit, $id));
        $response = $this->get("/visits/{$visit->visit_number}/medical-certificates/{$id}?print=1");
        $response->assertOk()->assertSee('Synthetic consented reason')->assertDontSee('Synthetic Later Patient Name')->assertDontSee('Synthetic Later Account Name')->assertDontSee('Synthetic Later Branch');
        $this->assertStringContainsString('background:#fff!important', $response->getContent());
        $this->assertStringContainsString("script-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertSame(1, AuditLog::query()->where('event', 'medical_certificate.print_view_opened')->count());
        foreach (AuditLog::query()->where('event', 'like', 'medical_certificate.%')->get() as $audit) {
            $this->assertStringNotContainsString('Synthetic consented reason', json_encode($audit->metadata));
        }
    }

    public function test_postgresql_refuses_document_action_mutations_and_counter_reuse(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $this->act($doctor, $visit, $this->command());
        foreach (["UPDATE medical_certificates SET encrypted_snapshot='changed'", 'DELETE FROM medical_certificates', 'TRUNCATE medical_certificates CASCADE', "UPDATE mc_actions SET action='void'", 'DELETE FROM mc_actions', 'TRUNCATE mc_actions', 'UPDATE mc_number_counters SET last_number=1', 'DELETE FROM mc_controls'] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail('Evidence mutation accepted: '.$sql);
            } catch (QueryException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_audit_failure_rolls_back_snapshot_command_counter_and_control(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $this->mock(AuditRecorder::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Synthetic audit failure'));
        try {
            $this->act($doctor, $visit, $this->command());
            $this->fail('Audit failure accepted');
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic audit failure', $e->getMessage());
        }
        foreach (['medical_certificates', 'mc_actions', 'mc_number_counters', 'mc_controls'] as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
    }

    public function test_first_issue_is_blocked_after_checkout_but_original_issuer_can_replace_and_void_after_payment(): void
    {
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $encounter = $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $id = $this->act($doctor, $visit, $this->command());
        app(CompleteConsultationService::class)->complete($doctor, $visit, ['expected_branch_id' => $visit->branch_id, 'visit_lock_version' => $visit->lock_version, 'queue_lock_version' => $queue->lock_version, 'encounter_lock_version' => $encounter->lock_version, 'lock_version' => null, 'service_deliveries' => []]);
        // Real finalised, paid billing evidence on another visit also remains byte-for-byte intact.
        [, $payCa, $paidVisit, $invoice] = $this->finalizedFixture();
        $this->selectBranch($payCa);
        $method = new PaymentMethod;
        $method->forceFill(['organisation_id' => $this->organisation->id, 'code' => 'cash', 'name' => 'Synthetic cash'])->save();
        app(PaymentService::class)->add($payCa, $paidVisit, $invoice, ['expected_branch_id' => $paidVisit->branch_id, 'lock_version' => $invoice->lock_version, 'amount_sen' => 4000, 'method' => 'cash', 'idempotency_key' => (string) Str::uuid()]);
        $this->selectBranch($ca);
        $builder = app(BillingBuilderService::class);
        $mcInvoice = $builder->build($ca, $visit->refresh(), ['expected_branch_id' => $visit->branch_id, 'lock_version' => null]);
        $mcInvoice = $builder->finalize($ca, $visit, $mcInvoice, ['expected_branch_id' => $visit->branch_id, 'lock_version' => $mcInvoice->lock_version]);
        app(PaymentService::class)->add($ca, $visit, $mcInvoice, ['expected_branch_id' => $visit->branch_id, 'lock_version' => $mcInvoice->lock_version, 'amount_sen' => 4000, 'method' => 'cash', 'idempotency_key' => (string) Str::uuid()]);
        $before = $this->evidence();
        $this->selectBranch($doctor);
        $replacement = $this->act($doctor, $visit, $this->command(['action' => 'replace', 'document_id' => $id, 'lock_version' => 1, 'change_reason' => 'details_corrected']));
        $this->assertSame($before, $this->evidence());
        $this->act($doctor, $visit, $this->command(['action' => 'void', 'document_id' => $replacement, 'lock_version' => 2, 'change_reason' => 'entered_in_error']));
        $this->assertSame($before, $this->evidence());
        $checkout = ConsultationCheckout::query()->where('visit_id', $paidVisit->id)->sole();
        $this->selectBranch($paidVisit->assignedDoctor);
        try {
            $this->act($paidVisit->assignedDoctor, $paidVisit, $this->command());
            $this->fail('First issue after checkout accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('certificate', $e->errors());
        }
    }

    public function test_branch_switch_denies_reads_and_fresh_revoked_permission_denies_writes(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $id = $this->act($doctor, $visit, $this->command());
        $otherBranch = Branch::query()->where('organisation_id', $this->organisation->id)->where('id', '<>', $this->branch->id)->firstOrFail();
        $ca = $this->actor('ca', $otherBranch);
        $this->selectBranch($ca, $otherBranch);
        $this->get("/visits/{$visit->visit_number}/medical-certificates")->assertNotFound();
        $this->get("/visits/{$visit->visit_number}/medical-certificates/{$id}?print=1")->assertNotFound();
        $this->selectBranch($doctor);
        $this->assertTrue($doctor->can('medical_certificates.issue.own'));
        $role = Role::query()->where('name', 'resident_doctor')->sole();
        $permission = Permission::query()->where('name', 'medical_certificates.issue.own')->sole();
        DB::table('role_has_permissions')->where('role_id', $role->id)->where('permission_id', $permission->id)->delete();
        try {
            $this->act($doctor, $visit, $this->command(['action' => 'void', 'document_id' => $id, 'lock_version' => 1, 'change_reason' => 'entered_in_error']));
            $this->fail('Stale grant accepted');
        } catch (AuthorizationException|HttpException $e) {
            $this->assertSame(1, DB::table('mc_actions')->count());
        }
    }

    public function test_branch_local_year_numbering_and_inclusive_days_are_deterministic(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 16:10:00', 'UTC'));
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $id = $this->act($doctor, $visit, $this->command(['end_date' => '2027-01-02']));
        $doc = DB::table('medical_certificates')->find($id);
        $this->assertSame('MC/KP/CHR/2027/000001', $doc->number);
        $snapshot = json_decode(Crypt::decryptString($doc->encrypted_snapshot), true);
        $this->assertSame('2', $snapshot['fields']['days_number']);
        $this->assertSame('two', $snapshot['fields']['days_words']);
        $this->assertSame('01/01/2027', $snapshot['fields']['issue_date']);
        $this->assertSame('2026-12-31 16:10:00.000000+00:00', $snapshot['issuedAtUtc']);
        $history = app(MedicalCertificateDirectory::class)->history($doctor, $visit);
        $this->assertSame('Asia/Kuala_Lumpur', $history['branchTimezone']);
        $this->assertSame('2026-12-31T16:10:00+00:00', $history['documents'][0]['issuedAt']);
    }

    public function test_a_wait_for_the_number_lock_that_crosses_new_year_midnight_keeps_one_year_and_one_instant(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 15:59:59', 'UTC'));
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $command = $this->command();
        $crossed = false;
        DB::listen(function ($query) use (&$crossed): void {
            if (! $crossed && str_contains($query->sql, 'pg_advisory_xact_lock') && str_contains((string) json_encode($query->bindings), 'mc-number:')) {
                $crossed = true;
                $this->travelTo(CarbonImmutable::parse('2026-12-31 16:00:01', 'UTC'));
            }
        });

        $id = $this->act($doctor, $visit, $command);

        $this->assertTrue($crossed);
        $doc = DB::table('medical_certificates')->find($id);
        $this->assertSame('MC/KP/CHR/2027/000001', $doc->number);
        $this->assertSame(0, DB::table('mc_number_counters')->where('year', 2026)->count());
        $this->assertSame(1, DB::table('mc_number_counters')->where('year', 2027)->count());
        $snapshot = json_decode(Crypt::decryptString($doc->encrypted_snapshot), true);
        $this->assertSame('01/01/2027', $snapshot['fields']['issue_date']);
        $this->assertSame('2026-12-31 16:00:01.000000+00:00', $snapshot['issuedAtUtc']);
    }

    public function test_logo_bytes_are_retained_privately_even_after_current_logo_is_removed(): void
    {
        Storage::fake('local');
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $director = $this->actor('director');
        $this->selectBranch($director);
        app(BusinessDetailsService::class)->save($director, [
            'expected_branch_id' => $this->branch->id, 'organisation_lock_version' => 0, 'branch_lock_version' => 0,
            'idempotency_key' => (string) Str::uuid(), 'legal_name' => 'Synthetic MC Group', 'clinic_name' => 'Synthetic MC Clinic',
            'address_line_1' => '42 Synthetic Street', 'postcode' => '50000', 'city' => 'Synthetic City', 'state' => 'Synthetic State', 'country' => 'MY', 'email' => 'clinic@mc.test',
        ], UploadedFile::fake()->image('synthetic-logo.png', 160, 90));
        $asset = BusinessDetailAsset::query()->sole();
        $this->selectBranch($doctor);
        $id = $this->act($doctor, $visit, $this->command());
        $before = app(MedicalCertificateDirectory::class)->snapshot($doctor, $visit, $id);
        $this->assertStringStartsWith('data:image/png;base64,', $before['snapshot']['letterhead']['logo']['url']);
        $this->assertStringNotContainsString($asset->path, json_encode($before));
        Storage::disk('local')->delete($asset->path);
        $this->assertSame($before, app(MedicalCertificateDirectory::class)->snapshot($doctor, $visit, $id));
        $this->assertStringNotContainsString('data:image/png', DB::table('medical_certificates')->find($id)->encrypted_snapshot);
    }

    private function saveLogo(): BusinessDetailAsset
    {
        $director = $this->actor('director');
        $this->selectBranch($director);
        app(BusinessDetailsService::class)->save($director, [
            'expected_branch_id' => $this->branch->id, 'organisation_lock_version' => 0, 'branch_lock_version' => 0,
            'idempotency_key' => (string) Str::uuid(), 'legal_name' => 'Synthetic MC Group', 'clinic_name' => 'Synthetic MC Clinic',
            'address_line_1' => '42 Synthetic Street', 'postcode' => '50000', 'city' => 'Synthetic City', 'state' => 'Synthetic State', 'country' => 'MY', 'email' => 'clinic@mc.test',
        ], UploadedFile::fake()->image('synthetic-logo.png', 160, 90));

        return BusinessDetailAsset::query()->sole();
    }

    public function test_an_issued_certificate_and_its_copy_show_the_configured_clinic_logo(): void
    {
        Storage::fake('local');
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $this->saveLogo();
        $this->selectBranch($doctor);

        $id = $this->act($doctor, $visit, $this->command());

        $snapshot = json_decode(Crypt::decryptString(DB::table('medical_certificates')->find($id)->encrypted_snapshot), true);
        $this->assertStringStartsWith('data:image/png;base64,', $snapshot['letterhead']['logo']['url']);
        $this->assertStringContainsString('<img class="mc-logo" src="data:image/png;base64,', $snapshot['html']);
        $this->assertStringContainsString('alt="Clinic logo"', $snapshot['html']);
        // The copy is the frozen snapshot, so it shows the same logo.
        $this->get("/visits/{$visit->visit_number}/medical-certificates/{$id}?print=1")->assertOk()
            ->assertSee('<img class="mc-logo" src="data:image/png;base64,', false);
    }

    public function test_a_certificate_without_a_configured_logo_prints_no_logo_image(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);

        $id = $this->act($doctor, $visit, $this->command());

        $snapshot = json_decode(Crypt::decryptString(DB::table('medical_certificates')->find($id)->encrypted_snapshot), true);
        $this->assertNull($snapshot['letterhead']['logo']);
        $this->assertStringNotContainsString('class="mc-logo"', $snapshot['html']);
    }

    public function test_issuing_is_refused_with_the_existing_message_when_the_configured_logo_file_is_missing(): void
    {
        Storage::fake('local');
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $asset = $this->saveLogo();
        $this->selectBranch($doctor);
        Storage::disk('local')->delete($asset->path);

        try {
            $this->act($doctor, $visit, $this->command());
            $this->fail('An MC was issued although the configured logo file is missing');
        } catch (ValidationException $e) {
            $this->assertSame(['The letterhead logo is unavailable. Restore it before issuing.'], $e->errors()['certificate']);
        }

        $this->assertSame(0, DB::table('medical_certificates')->count());
        $this->assertSame(0, DB::table('mc_number_counters')->count());
    }

    public function test_first_issue_after_reopened_checkout_is_still_blocked_and_migration_grants_are_additive(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $encounter = $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $checkout = app(CompleteConsultationService::class)->complete($doctor, $visit, ['expected_branch_id' => $visit->branch_id, 'visit_lock_version' => $visit->lock_version, 'queue_lock_version' => $queue->lock_version, 'encounter_lock_version' => $encounter->lock_version, 'lock_version' => null, 'service_deliveries' => []]);
        app(ReopenConsultationCheckoutService::class)->reopen($doctor, $visit, ['expected_branch_id' => $visit->branch_id, 'visit_lock_version' => $visit->lock_version, 'checkout_lock_version' => $checkout->lock_version]);
        try {
            $this->act($doctor, $visit, $this->command());
            $this->fail('First issue after reopened checkout accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('certificate', $e->errors());
        }
        $before = DB::table('role_has_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->toJson();
        $migration = require database_path('migrations/2026_10_19_001300_grant_medical_certificate_permissions.php');
        $migration->up();
        $migration->up();
        $migration->down();
        $this->assertSame($before, DB::table('role_has_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->toJson());
    }

    public function test_fresh_branch_activation_overrides_a_cached_branch_inside_the_same_request(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $id = $this->act($doctor, $visit, $this->command());
        $this->assertTrue(app(BranchAccessService::class)->activeBranch($doctor)->is_active);
        DB::table('branches')->where('id', $this->branch->id)->update(['is_active' => false]);
        try {
            $this->act($doctor, $visit, $this->command(['action' => 'void', 'document_id' => $id, 'lock_version' => 1, 'change_reason' => 'entered_in_error']));
            $this->fail('Cached active branch accepted');
        } catch (ModelNotFoundException|HttpException $e) {
            $this->assertSame(1, DB::table('mc_actions')->count());
        }
    }

    /** Owner decision 2026-11-30: new certificates use revision 3, the clinic's current certificate template, in English only (still DRAFT). */
    public function test_a_new_certificate_uses_the_english_draft_paper_layout_revision_3(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $visit->patient->forceFill(['full_name' => "Synthetic O'Neil & Sons", 'lock_version' => $visit->patient->lock_version + 1])->save();
        $today = CarbonImmutable::now($this->branch->timezone);
        $id = $this->act($doctor, $visit, $this->command(['end_date' => $today->addDays(2)->toDateString()]));

        $snapshot = json_decode(Crypt::decryptString(DB::table('medical_certificates')->find($id)->encrypted_snapshot), true);
        $this->assertSame(3, $snapshot['templateRevision']);
        $this->assertSame('mc-a4-v3', $snapshot['rendererVersion']);
        $this->assertTrue($snapshot['productionApproved']);
        $html = $snapshot['html'];
        $this->assertStringNotContainsString('DRAFT WORDING', $html);
        foreach (['<h1>MEDICAL CERTIFICATE</h1>', '<strong>MC No:</strong> MC/KP/CHR/', '<strong>Date:</strong> '.$today->format('d/m/Y'),
            'will be unfit on duty <strong class="mc-u">3</strong> day(s) (from <strong class="mc-u">'.$today->format('d/m/Y').'</strong> until <strong class="mc-u">'.$today->addDays(2)->format('d/m/Y').'</strong>)',
            'He/She is to be re-examined on _______ He/She is able to resume duties from _______',
            '<strong>Diagnosis</strong> ____________________________________________', '________________________</div>',
            '(NOT VALID IN THE COURT OF LAW)', 'Synthetic MC Doctor (MMC No: '.(100000 + $doctor->id).')'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        // Every merged value is escaped: the name's apostrophe and ampersand cannot become markup.
        $this->assertStringContainsString('<strong>Synthetic O&#039;Neil &amp; Sons</strong>', $html);
        $this->assertStringNotContainsString("O'Neil & Sons", $html);
        $this->assertStringNotContainsString('Wet signature', $html);
        foreach (['DRAF —', 'Dikeluarkan', 'Rekod kandungan', 'TIDAK SAH'] as $malay) {
            $this->assertStringNotContainsString($malay, $html);
        }
        $this->assertStringNotContainsString('Synthetic diagnosis', $html);
        $this->get("/visits/{$visit->visit_number}/medical-certificates/{$id}?print=1")->assertOk()->assertSee('(NOT VALID IN THE COURT OF LAW)')
            // The on-screen print instruction never reaches the paper; only "COPY — <status>" prints.
            ->assertSee('.copy-help{display:none}', false)->assertSee('COPY — CURRENT<span class="copy-help">', false);
    }

    public function test_the_mc_prints_both_clinic_phones_in_the_shared_style_and_the_issue_time_in_clinic_time(): void
    {
        // 16:10 UTC on 31 Dec is 00:10 on 1 Jan in Kuala Lumpur: the printed date and time follow the branch, from the same instant.
        $this->travelTo(CarbonImmutable::parse('2026-12-31 16:10:00', 'UTC'));
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $director = $this->actor('director');
        $this->selectBranch($director);
        app(BusinessDetailsService::class)->save($director, [
            'expected_branch_id' => $this->branch->id, 'organisation_lock_version' => 0, 'branch_lock_version' => 0,
            'idempotency_key' => (string) Str::uuid(), 'legal_name' => 'Synthetic MC Group', 'clinic_name' => 'Synthetic MC Clinic',
            'address_line_1' => '42 Synthetic Street', 'postcode' => '50000', 'city' => 'Synthetic City', 'state' => 'Synthetic State', 'country' => 'MY',
            'email' => 'clinic@mc.test', 'phone' => '+60321110000', 'phone_secondary' => '+60123456789',
        ], null);
        $this->selectBranch($doctor);
        $id = $this->act($doctor, $visit, $this->command(['end_date' => '2027-01-02']));

        $snapshot = json_decode(Crypt::decryptString(DB::table('medical_certificates')->find($id)->encrypted_snapshot), true);
        $html = $snapshot['html'];
        $this->assertStringContainsString('Tel: 03-2111 0000 / 012-345 6789', $html);
        $this->assertStringNotContainsString('+60321110000', $html);
        $this->assertStringContainsString('Email: clinic@mc.test', $html);
        $this->assertSame('01/01/2027', $snapshot['fields']['issue_date']);
        $this->assertSame('1 Jan 2027, 12:10 AM', $snapshot['issuedAtLocal']);
        $this->assertSame('Kuala Lumpur', $snapshot['issuedAtZone']);
        $this->assertStringContainsString('Issued at: 1 Jan 2027, 12:10 AM (Kuala Lumpur)&nbsp;· EN revision 3&nbsp;· mc-a4-v3', $html);
        $this->assertStringNotContainsString('Issued at (UTC)', $html);
        // The stored evidence stays in UTC.
        $this->assertSame('2026-12-31 16:10:00.000000+00:00', $snapshot['issuedAtUtc']);
    }

    public function test_the_mc_prints_one_phone_without_a_slash_when_there_is_no_second_phone(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $director = $this->actor('director');
        $this->selectBranch($director);
        app(BusinessDetailsService::class)->save($director, [
            'expected_branch_id' => $this->branch->id, 'organisation_lock_version' => 0, 'branch_lock_version' => 0,
            'idempotency_key' => (string) Str::uuid(), 'legal_name' => 'Synthetic MC Group', 'clinic_name' => 'Synthetic MC Clinic',
            'address_line_1' => '42 Synthetic Street', 'postcode' => '50000', 'city' => 'Synthetic City', 'state' => 'Synthetic State', 'country' => 'MY',
            'phone' => '+60321110000',
        ], null);
        $this->selectBranch($doctor);
        $id = $this->act($doctor, $visit, $this->command());

        $html = json_decode(Crypt::decryptString(DB::table('medical_certificates')->find($id)->encrypted_snapshot), true)['html'];
        $this->assertStringContainsString('Tel: 03-2111 0000', $html);
        $this->assertStringNotContainsString('Tel: 03-2111 0000 /', $html);
        $this->assertStringNotContainsString('Email:', $html);
    }

    public function test_a_new_certificate_cannot_be_issued_in_bahasa_melayu(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);

        try {
            $this->act($doctor, $visit, $this->command(['language' => 'bm']));
            $this->fail('A Bahasa Melayu certificate must be refused (English only, owner decision 2026-11-30).');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('language', $e->errors());
        }
        $this->assertSame(0, DB::table('medical_certificates')->count());
    }

    public function test_the_diagnosis_line_prints_only_the_consented_reason(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $id = $this->act($doctor, $visit, $this->command(['reason' => 'Synthetic consented reason', 'reason_consent' => true]));

        $html = json_decode(Crypt::decryptString(DB::table('medical_certificates')->find($id)->encrypted_snapshot), true)['html'];
        $this->assertStringContainsString('<strong>Diagnosis</strong> Synthetic consented reason', $html);
        $this->assertStringNotContainsString('Diagnosis</strong> ____', $html);
    }

    public function test_revision_1_stays_unchanged_and_the_database_still_refuses_approved_or_mismatched_rows(): void
    {
        $this->assertStringContainsString('was examined on {{examination_date}}', (string) DB::table('mc_template_revisions')->where(['language' => 'en', 'revision' => 1])->value('wording'));
        $this->assertSame(['mc-a4-v1', 'mc-a4-v2', 'mc-a4-v3'], DB::table('mc_template_revisions')->where('language', 'en')->orderBy('revision')->pluck('renderer_version')->all());
        $this->assertSame(['mc-a4-v1', 'mc-a4-v2'], DB::table('mc_template_revisions')->where('language', 'bm')->orderBy('revision')->pluck('renderer_version')->all());
        foreach ([['revision' => 4, 'renderer_version' => 'mc-a4-v3', 'production_approved' => false], ['revision' => 3, 'renderer_version' => 'mc-a4-v2', 'production_approved' => false],
            ['revision' => 2, 'renderer_version' => 'mc-a4-v2', 'production_approved' => true], ['revision' => 3, 'renderer_version' => 'mc-a4-v3', 'language' => 'bm', 'production_approved' => false]] as $row) {
            DB::beginTransaction();
            try {
                DB::table('mc_template_revisions')->insert(['language' => 'en', 'title' => 'Synthetic', 'wording' => 'Synthetic wording', 'merge_fields' => '[]', 'created_at' => now(), ...$row]);
                $this->fail('A template row outside the known revisions, a Bahasa Melayu revision 3, or an approved row of a revision other than English 3, must be refused.');
            } catch (QueryException) {
                $this->assertTrue(true);
            } finally {
                DB::rollBack();
            }
        }
    }

    public function test_a_copy_issued_while_the_revision_was_draft_keeps_its_draft_banner(): void
    {
        // Approval is read from the template row at issuance and frozen in the snapshot. Simulate a copy issued before the
        // release by switching the append-only guard off for this statement only inside the test transaction.
        DB::statement('ALTER TABLE mc_template_revisions DISABLE TRIGGER mc_template_immutable');
        DB::statement('ALTER TABLE mc_template_revisions DROP CONSTRAINT mc_template_shape');
        DB::table('mc_template_revisions')->where('language', 'en')->where('revision', 3)->update(['production_approved' => false]);
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->verified($doctor);
        $id = $this->act($doctor, $visit, $this->command());
        $snapshot = json_decode(Crypt::decryptString(DB::table('medical_certificates')->find($id)->encrypted_snapshot), true);
        $this->assertFalse($snapshot['productionApproved']);
        $this->assertStringContainsString('DRAFT WORDING', $snapshot['html']);
        // Approving the row afterwards never rewrites the frozen copy.
        DB::table('mc_template_revisions')->where('language', 'en')->where('revision', 3)->update(['production_approved' => true]);
        $again = json_decode(Crypt::decryptString(DB::table('medical_certificates')->find($id)->encrypted_snapshot), true);
        $this->assertFalse($again['productionApproved']);
        $this->assertStringContainsString('DRAFT WORDING', $again['html']);
    }

    public function test_release_approves_only_the_current_revisions(): void
    {
        $this->assertSame([3], DB::table('mc_template_revisions')->where('production_approved', true)->pluck('revision')->map(fn ($r) => (int) $r)->all());
        $this->assertSame(2, DB::table('referral_template_revisions')->where('production_approved', true)->count());
        $this->assertSame(2, DB::table('attendance_template_revisions')->where('production_approved', true)->count());
    }

    public function test_referral_and_attendance_approval_is_refused_for_any_revision_but_the_released_one(): void
    {
        foreach (['referral' => 'referral-a4-v1', 'attendance' => 'attendance-a4-v1'] as $kind => $renderer) {
            foreach ([2, 1] as $revision) {
                DB::beginTransaction();
                try {
                    DB::table("{$kind}_template_revisions")->insert(['language' => 'en', 'revision' => $revision, 'renderer_version' => $renderer, 'production_approved' => true, 'wording' => '{}']);
                    $this->fail("An approved {$kind} row for revision {$revision} must be refused.");
                } catch (QueryException) {
                    $this->assertTrue(true);
                } finally {
                    DB::rollBack();
                }
            }
            $this->assertSame(2, DB::table("{$kind}_template_revisions")->where('production_approved', true)->count());
        }
    }
}
