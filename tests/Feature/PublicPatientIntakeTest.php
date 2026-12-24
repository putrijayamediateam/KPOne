<?php

namespace Tests\Feature;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\Organisation;
use App\Domain\Organisation\Models\PublicCheckInLink;
use App\Domain\Organisation\Services\PublicCheckInLinkService;
use App\Domain\Patient\Models\Patient;
use App\Domain\Patient\Models\PublicIntakeSession;
use App\Domain\Patient\Models\PublicPatientIntake;
use App\Domain\Patient\Services\PublicIntakeReviewService;
use App\Domain\Patient\Services\PublicPatientIntakeService;
use App\Domain\Queue\Display\RoomCallService;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Visit\Models\Panel;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitReasonService;
use App\Http\Controllers\PublicCheckInController;
use App\Http\Middleware\ValidatePublicIntakeProxy;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Visit\VisitTestCase;

class PublicPatientIntakeTest extends VisitTestCase
{
    private static int $publicIpSequence = 10;

    public function test_public_qr_exchange_and_accepted_status_never_expose_a_visit_panel_note(): void
    {
        [$token, $session] = $this->publicSession();
        $note = 'Synthetic confidential employer note';
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $panel = Panel::factory()->create(['organisation_id' => $this->organisation->id]);
        $doctor = $this->actor('resident_doctor');
        $this->post(route('registration-review.accept', $intake->public_id), [
            'lock_version' => $intake->lock_version, 'idempotency_key' => (string) Str::uuid(), 'resolution' => 'create',
            'duplicate_override' => true, 'priority' => 'normal', 'coverage_type' => 'panel', 'panel_id' => $panel->id,
            'coverage_verified' => true, 'assigned_doctor_user_id' => $doctor->id,
            'visit_reason_public_ids' => [app(VisitReasonService::class)->create($ca, 'Synthetic note test reason')->public_id],
        ])->assertSessionHasNoErrors();
        $visit = Visit::query()->findOrFail($intake->refresh()->visit_id);
        $visit->forceFill(['coverage_panel_note' => $note])->save();
        $this->get(route('public-intake.status'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('status.state', 'accepted')->missing('status.panelNote')->missing('status.coverage_panel_note'))->assertDontSee($note);
        $fresh = $this->postJson(route('public-intake.exchange'), ['link_token' => $token])->assertCreated();
        $serialized = json_encode($fresh->json(), JSON_THROW_ON_ERROR);
        foreach ([$note, 'panelNote', 'coverage_panel_note'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $serialized);
        }
    }

    public function test_public_exchange_only_exposes_active_panels_for_the_link_organisation(): void
    {
        $active = Panel::factory()->create([
            'organisation_id' => $this->organisation->id,
            'name' => 'Synthetic Active Panel',
        ]);
        $inactive = Panel::factory()->create([
            'organisation_id' => $this->organisation->id,
            'is_active' => false,
        ]);
        $otherOrganisation = Organisation::query()->create([
            'code' => 'SYN-PANEL-'.Str::upper(Str::random(6)),
            'name' => 'Synthetic Other Panel Organisation',
            'is_active' => true,
        ]);
        $foreign = Panel::factory()->create([
            'organisation_id' => $otherOrganisation->id,
        ]);

        [, $session] = $this->publicSession();
        $options = $session['panelOptions'];

        $this->assertContains(['id' => $active->id, 'name' => $active->name], $options);
        $this->assertNotContains(['id' => $inactive->id, 'name' => $inactive->name], $options);
        $this->assertNotContains(['id' => $foreign->id, 'name' => $foreign->name], $options);
        foreach ($options as $option) {
            $this->assertSame(['id', 'name'], array_keys($option));
        }
    }

    public function test_review_actions_return_to_the_review_page_not_the_last_full_page(): void
    {
        [, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $review = route('registration-review.show', $intake->public_id);

        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);
        // The session's last recorded full page is the patient's own status page, as when both are open in one browser.
        $this->withSession(['_previous' => ['url' => route('public-intake.status')]]);

        $this->patch(route('registration-review.correct', $intake->public_id), $this->payload($session, [
            'lock_version' => $intake->lock_version,
        ]))->assertRedirect($review);

        // An accept that is refused (no doctor, no visit reason) stays on the review page and shows the errors.
        $this->post(route('registration-review.accept', $intake->public_id), [
            'lock_version' => $intake->refresh()->lock_version,
            'idempotency_key' => (string) Str::uuid(),
            'resolution' => 'create',
            'priority' => 'normal',
            'coverage_type' => 'self_pay',
        ])->assertRedirect($review)->assertSessionHasErrors();
        $this->assertSame(0, Visit::count());
    }

    public function test_patient_reported_panel_coverage_stays_encrypted_until_ca_confirms_visit_coverage(): void
    {
        $reportedPanel = Panel::factory()->create([
            'organisation_id' => $this->organisation->id,
            'name' => 'Synthetic Reported Panel',
        ]);
        $verifiedPanel = Panel::factory()->create([
            'organisation_id' => $this->organisation->id,
            'name' => 'Synthetic Verified Panel',
        ]);
        [, $session] = $this->publicSession();
        $before = [Patient::count(), Visit::count(), QueueEntry::count()];

        $this->postJson(route('public-intake.submit'), $this->payload($session, [
            'coverage_type' => 'panel',
            'panel_id' => $reportedPanel->id,
            'coverage_member_reference' => '  SYNTH-MEMBER-01 ',
        ]))->assertCreated();

        $intake = PublicPatientIntake::query()->sole();
        $this->assertSame($before, [Patient::count(), Visit::count(), QueueEntry::count()]);
        $this->assertSame([
            'type' => 'panel',
            'panel_id' => $reportedPanel->id,
            'member_reference' => 'SYNTH-MEMBER-01',
        ], $intake->encrypted_payload['coverage']);
        $storedPayload = (string) DB::table('public_patient_intakes')
            ->where('id', $intake->id)
            ->value('encrypted_payload');
        $this->assertStringNotContainsString('SYNTH-MEMBER-01', $storedPayload);

        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);
        $detail = app(PublicIntakeReviewService::class)->detail($reviewer, $intake->public_id);
        $this->assertSame('panel', $detail['fields']['coverage_type']);
        $this->assertSame($reportedPanel->id, $detail['fields']['panel_id']);
        $this->assertSame('SYNTH-MEMBER-01', $detail['fields']['coverage_member_reference']);

        $this->patch(route('registration-review.correct', $intake->public_id), $this->payload($session, [
            'lock_version' => $intake->lock_version,
            'coverage_type' => 'panel',
            'panel_id' => $reportedPanel->id,
            'coverage_member_reference' => 'SYNTH-MEMBER-CORRECTED',
        ]))->assertRedirect();

        $intake->refresh();
        $this->assertSame('SYNTH-MEMBER-CORRECTED', $intake->encrypted_payload['coverage']['member_reference']);
        $this->assertSame($before, [Patient::count(), Visit::count(), QueueEntry::count()]);

        $doctor = $this->actor('resident_doctor');
        $reason = app(VisitReasonService::class)->create($reviewer, 'Synthetic coverage verification');
        $this->post(route('registration-review.accept', $intake->public_id), [
            'lock_version' => $intake->lock_version,
            'idempotency_key' => (string) Str::uuid(),
            'resolution' => 'create',
            'patient_number' => null,
            'duplicate_override' => true,
            'assigned_doctor_user_id' => $doctor->id,
            'visit_reason_public_ids' => [$reason->public_id],
            'priority' => 'normal',
            'coverage_type' => 'panel',
            'panel_id' => $verifiedPanel->id,
            'coverage_member_reference' => 'SYNTH-CA-VERIFIED-01',
            'confirm_repeat' => false,
        ])->assertSessionHasErrors('coverage_verified');
        $this->assertSame($before, [Patient::count(), Visit::count(), QueueEntry::count()]);

        $this->post(route('registration-review.accept', $intake->public_id), [
            'lock_version' => $intake->lock_version,
            'idempotency_key' => (string) Str::uuid(),
            'resolution' => 'create',
            'patient_number' => null,
            'duplicate_override' => true,
            'assigned_doctor_user_id' => $doctor->id,
            'visit_reason_public_ids' => [$reason->public_id],
            'priority' => 'normal',
            'coverage_type' => 'panel',
            'panel_id' => $verifiedPanel->id,
            'coverage_member_reference' => 'SYNTH-CA-VERIFIED-01',
            'coverage_verified' => true,
            'confirm_repeat' => false,
        ])->assertRedirect();

        $intake->refresh();
        $visit = Visit::query()->findOrFail($intake->visit_id);
        $this->assertSame($verifiedPanel->id, $visit->panel_id);
        $this->assertSame('Synthetic Verified Panel', $visit->coverage_panel_name_snapshot);
        $this->assertSame('SYNTH-CA-VERIFIED-01', $visit->coverage_member_reference);
        $acceptedAudit = AuditLog::query()
            ->where('event', 'public_intake.accepted')
            ->sole();
        $this->assertStringNotContainsString(
            'SYNTH-CA-VERIFIED-01',
            json_encode($acceptedAudit->metadata, JSON_THROW_ON_ERROR),
        );
        $this->assertSame([
            $before[0] + 1,
            $before[1] + 1,
            $before[2] + 1,
        ], [Patient::count(), Visit::count(), QueueEntry::count()]);
    }

    public function test_public_intake_rejects_inactive_and_foreign_organisation_panels(): void
    {
        $inactive = Panel::factory()->create([
            'organisation_id' => $this->organisation->id,
            'is_active' => false,
        ]);
        $otherOrganisation = Organisation::query()->create([
            'code' => 'SYN-PANEL-'.Str::upper(Str::random(6)),
            'name' => 'Synthetic Foreign Panel Organisation',
            'is_active' => true,
        ]);
        $foreign = Panel::factory()->create([
            'organisation_id' => $otherOrganisation->id,
        ]);
        [, $session] = $this->publicSession();

        foreach ([$inactive, $foreign] as $panel) {
            $this->postJson(route('public-intake.submit'), $this->payload($session, [
                'coverage_type' => 'panel',
                'panel_id' => $panel->id,
                'coverage_member_reference' => 'SYNTH-MEMBER-02',
            ]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('panel_id');
        }

        $this->assertDatabaseCount('public_patient_intakes', 0);
        $this->assertSame([0, 0, 0], [Patient::count(), Visit::count(), QueueEntry::count()]);
    }

    public function test_public_proxy_policy_is_request_scoped_even_when_downstream_throws(): void
    {
        $originalProxies = ['127.0.0.9'];
        $originalHeaders = Request::HEADER_X_FORWARDED_FOR;
        Request::setTrustedProxies($originalProxies, $originalHeaders);
        config(['public-intake.trusted_proxies' => ['127.0.0.1']]);

        try {
            $response = app(ValidatePublicIntakeProxy::class)->handle(
                Request::create('/check-in'),
                function (): Response {
                    $this->assertSame(['127.0.0.1'], Request::getTrustedProxies());

                    return new Response('ok');
                },
            );

            $this->assertSame('ok', $response->getContent());
            $this->assertSame($originalProxies, Request::getTrustedProxies());
            $this->assertSame($originalHeaders, Request::getTrustedHeaderSet());

            try {
                app(ValidatePublicIntakeProxy::class)->handle(
                    Request::create('/check-in'),
                    fn (): never => throw new RuntimeException('synthetic downstream failure'),
                );
                $this->fail('The synthetic downstream exception was not raised.');
            } catch (RuntimeException $exception) {
                $this->assertSame('synthetic downstream failure', $exception->getMessage());
            }

            $this->assertSame($originalProxies, Request::getTrustedProxies());
            $this->assertSame($originalHeaders, Request::getTrustedHeaderSet());
        } finally {
            Request::setTrustedProxies([], -1);
        }
    }

    public function test_submission_is_encrypted_staged_idempotent_and_privacy_safe(): void
    {
        [$token, $session] = $this->publicSession();
        $payload = $this->payload($session);
        $before = [Patient::count(), Visit::count(), QueueEntry::count()];

        $response = $this->postJson(route('public-intake.submit'), $payload)
            ->assertCreated()
            ->assertJsonPath('state', PublicPatientIntake::STATUS_PENDING);

        $this->assertSame($before, [Patient::count(), Visit::count(), QueueEntry::count()]);
        $this->assertDatabaseCount('public_patient_intakes', 1);
        $intake = PublicPatientIntake::query()->sole();
        $rawStored = (string) DB::table('public_patient_intakes')->where('id', $intake->id)->value('encrypted_payload');
        $this->assertStringNotContainsString('Synthetic Intake Person', $rawStored);
        $this->assertStringNotContainsString('SYNQ1B2', $rawStored);
        $this->assertSame('Synthetic Intake Person', $intake->encrypted_payload['patient']['full_name']);

        // The browser deletes the submission cookie after success; the protected
        // status context alone must support exact replay without a second write.
        $this->withCookie((string) config('public-intake.submission_cookie'), str_repeat('x', 43));
        $this->postJson(route('public-intake.submit'), $payload)->assertCreated();
        $this->assertDatabaseCount('public_patient_intakes', 1);
        $this->assertSame(1, AuditLog::query()->where('event', 'public_intake.submitted')->count());

        $changed = $payload;
        $changed['full_name'] = 'Changed Synthetic Person';
        $this->postJson(route('public-intake.submit'), $changed)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('submission');
        $this->assertDatabaseCount('public_patient_intakes', 1);

        $receipt = $session['statusReceipt'];
        $this->get(route('public-intake.status'))
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (Assert $page) => $page
                ->component('PublicCheckIn/Status')
                ->where('status.state', 'pending')
                ->where('status.queueNumber', null)
                ->missing('patient')->missing('visit')->missing('organisationId'));

        $auditJson = AuditLog::query()->where('event', 'public_intake.submitted')->sole()->toJson();
        foreach (['Synthetic Intake Person', 'SYNQ1B2', '+60123456789', $session['nonce'], $receipt] as $secret) {
            $this->assertStringNotContainsString($secret, $auditJson);
        }
    }

    public function test_public_bearers_are_confined_to_fragment_exchange_and_protected_cookies(): void
    {
        $director = $this->actor('director');
        $issued = app(PublicCheckInLinkService::class)->issue($director, $this->branch, 'Bearer-free test');
        $rawToken = $issued['rawToken'];
        // This test proves the request-scheme fallback (R1-09); pin session.secure
        // to unset so the assertion below is independent of the ambient deployment
        // config. test_protected_cookie_secure_flag_follows_the_deployment_session_config_when_set
        // covers the explicitly-configured cases.
        config(['session.secure' => null, 'public-intake.trusted_proxies' => ['127.0.0.1']]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https']);

        $exchange = $this->postJson(route('public-intake.exchange'), ['link_token' => $rawToken])
            ->assertCreated()
            ->assertJsonMissing(['link_token' => $rawToken])
            ->assertJsonMissingPath('nonce')
            ->assertJsonMissingPath('statusReceipt')
            ->assertJsonMissingPath('idempotencyKey');
        $session = $this->installPublicCookies($exchange);
        $statusReceipt = $session['statusReceipt'];
        foreach ([(string) config('public-intake.submission_cookie'), (string) config('public-intake.status_cookie')] as $cookieName) {
            $cookie = $exchange->getCookie($cookieName, false);
            $this->assertNotNull($cookie);
            $this->assertTrue($cookie->isHttpOnly(), $cookieName.' must be HttpOnly.');
            $this->assertTrue($cookie->isSecure(), $cookieName.' must be Secure on HTTPS.');
            $this->assertSame('lax', $cookie->getSameSite());
            $this->assertSame('/check-in', $cookie->getPath());
        }
        $exchangeWire = $exchange->getContent().json_encode($exchange->headers->all(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($rawToken, $exchangeWire);
        $this->assertStringNotContainsString($statusReceipt, $exchangeWire);

        $submitted = $this->postJson(route('public-intake.submit'), $this->payload($session))
            ->assertCreated()
            ->assertJsonPath('statusUrl', route('public-intake.status'));
        $submissionWire = $submitted->getContent().json_encode($submitted->headers->all(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($rawToken, $submissionWire);
        $this->assertStringNotContainsString($statusReceipt, $submissionWire);

        $this->get(route('public-checkin.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PublicCheckIn/Show')
                ->where('statusAvailable', true)
                ->where('branch', null)
                ->where('intakeSession', null));
        $this->get(route('public-intake.status'))->assertOk();

        $this->get('/check-in/'.$rawToken)->assertNotFound();
        $this->get('/check-in/status/'.$statusReceipt)->assertNotFound();

        $auditBytes = AuditLog::query()->get()->toJson();
        $this->assertStringNotContainsString($rawToken, $auditBytes);
        $this->assertStringNotContainsString($statusReceipt, $auditBytes);
    }

    public function test_protected_cookie_secure_flag_follows_the_deployment_session_config_when_set(): void
    {
        $director = $this->actor('director');
        $cookieName = (string) config('public-intake.submission_cookie');
        $rawToken = app(PublicCheckInLinkService::class)->issue($director, $this->branch, 'Secure-flag test')['rawToken'];
        $exchangeOverPlainRequest = function () use ($rawToken) {
            $plainUrl = preg_replace('/^https:/', 'http:', route('public-intake.exchange'));

            return $this->postJson($plainUrl, ['link_token' => $rawToken])
                ->assertCreated();
        };

        // Deployment explicitly requires Secure cookies: honoured even over a
        // plain request (a load balancer terminates TLS upstream, so the
        // application process itself never sees an HTTPS request).
        config(['session.secure' => true]);
        $secureConfigured = $exchangeOverPlainRequest()->getCookie($cookieName, false);
        $this->assertNotNull($secureConfigured);
        $this->assertTrue($secureConfigured->isSecure(), 'session.secure=true must force Secure regardless of request scheme.');

        // Deployment leaves it unset: falls back to the request's own (plain,
        // non-HTTPS) scheme. The reverse fallback direction — an unset config
        // deferring to a genuinely HTTPS request — is proven by
        // test_public_bearers_are_confined_to_fragment_exchange_and_protected_cookies.
        config(['session.secure' => null]);
        $fallback = $exchangeOverPlainRequest()->getCookie($cookieName, false);
        $this->assertNotNull($fallback);
        $this->assertFalse($fallback->isSecure(), 'an unset session.secure must fall back to the plain request scheme.');

        // Deployment explicitly disables Secure (local/dev over HTTP): honoured
        // even when the request itself reports HTTPS.
        config(['session.secure' => false, 'public-intake.trusted_proxies' => ['127.0.0.1']]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https']);
        $forcedInsecureCookie = $exchangeOverPlainRequest()->getCookie($cookieName, false);
        $this->assertNotNull($forcedInsecureCookie);
        $this->assertFalse($forcedInsecureCookie->isSecure(), 'session.secure=false must force non-Secure even over HTTPS.');
    }

    public function test_json_exchange_removes_the_bearer_from_the_active_request_input_source(): void
    {
        $director = $this->actor('director');
        $issued = app(PublicCheckInLinkService::class)->issue($director, $this->branch, 'JSON input redaction');
        $request = Request::create(
            route('public-intake.exchange'),
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['link_token' => $issued['rawToken']], JSON_THROW_ON_ERROR),
        );

        app(PublicCheckInController::class)->exchange(
            $request,
            app(PublicCheckInLinkService::class),
            app(PublicPatientIntakeService::class),
        );

        $this->assertNull($request->input('link_token'));
        $this->assertFalse($request->json()->has('link_token'));
        $this->assertSame([], $request->all());
    }

    public function test_existing_status_context_does_not_block_a_fresh_qr_exchange(): void
    {
        [$rawToken, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();

        $this->get(route('public-checkin.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('statusAvailable', true)
                ->where('intakeSession', null));

        $freshExchange = $this->postJson(route('public-intake.exchange'), ['link_token' => $rawToken])
            ->assertCreated();
        $freshSession = $this->installPublicCookies($freshExchange);
        $this->assertNotSame($session['nonce'], $freshSession['nonce']);
        $this->assertNotSame($session['statusReceipt'], $freshSession['statusReceipt']);
        $this->get(route('public-intake.status'))->assertNotFound();
        $this->assertDatabaseCount('public_patient_intakes', 1);
    }

    public function test_fresh_cross_branch_qr_exchange_replaces_an_active_resumable_session(): void
    {
        [, $oldSession] = $this->publicSession();
        $alternateBranch = Branch::query()
            ->where('organisation_id', $this->organisation->id)
            ->whereKeyNot($this->branch->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->firstOrFail();
        $director = $this->actor('director');
        $issued = app(PublicCheckInLinkService::class)->issue($director, $alternateBranch, 'Fresh cross-branch QR');

        $freshExchange = $this->postJson(route('public-intake.exchange'), ['link_token' => $issued['rawToken']])
            ->assertCreated()
            ->assertJsonPath('branch.name', $alternateBranch->name);
        $freshSession = $this->installPublicCookies($freshExchange);

        $this->assertNotSame($oldSession['nonce'], $freshSession['nonce']);
        $this->assertNotSame($oldSession['statusReceipt'], $freshSession['statusReceipt']);
        $this->assertSame(2, PublicIntakeSession::query()->count());
        $this->assertSame(
            $alternateBranch->id,
            PublicIntakeSession::query()
                ->where('nonce_digest', hash('sha256', $freshSession['nonce']))
                ->value('branch_id'),
        );
        $this->assertDatabaseCount('public_patient_intakes', 0);
    }

    public function test_failed_qr_exchange_cannot_resume_stale_protected_cookies_after_reload(): void
    {
        [, $oldSession] = $this->publicSession();
        $attemptCookie = (string) config('public-intake.exchange_attempt_cookie');

        $this->withUnencryptedCookie($attemptCookie, '1');
        $this->get(route('public-intake.status'))->assertNotFound();

        $reload = $this->get(route('public-checkin.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('statusAvailable', false)
                ->where('branch', null)
                ->where('intakeSession', null));

        $reload->assertCookieExpired((string) config('public-intake.submission_cookie'));
        $reload->assertCookieExpired((string) config('public-intake.status_cookie'));
        $reload->assertCookieExpired($attemptCookie);
        $this->postJson(route('public-intake.submit'), $this->payload($oldSession))->assertNotFound();
        $this->assertDatabaseCount('public_patient_intakes', 0);
    }

    public function test_throttled_qr_exchange_cannot_revive_stale_protected_cookies(): void
    {
        [$rawToken, $oldSession] = $this->publicSession();

        for ($request = 1; $request <= 9; $request++) {
            $this->postJson(route('public-intake.exchange'), ['link_token' => $rawToken])
                ->assertCreated();
        }

        $attemptCookie = (string) config('public-intake.exchange_attempt_cookie');
        $this->withUnencryptedCookie($attemptCookie, '1');
        $this->postJson(route('public-intake.exchange'), ['link_token' => $rawToken])
            ->assertTooManyRequests();

        $reload = $this->get(route('public-checkin.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('statusAvailable', false)
                ->where('branch', null)
                ->where('intakeSession', null));

        $reload->assertCookieExpired((string) config('public-intake.submission_cookie'));
        $reload->assertCookieExpired((string) config('public-intake.status_cookie'));
        $reload->assertCookieExpired($attemptCookie);
        $this->postJson(route('public-intake.submit'), $this->payload($oldSession))->assertNotFound();
        $this->assertDatabaseCount('public_patient_intakes', 0);
    }

    public function test_expired_status_context_cannot_read_or_replay_an_intake(): void
    {
        [, $session] = $this->publicSession();
        $payload = $this->payload($session);
        $this->postJson(route('public-intake.submit'), $payload)->assertCreated();
        PublicIntakeSession::query()->update(['expires_at' => now()->subSecond()]);

        $this->get(route('public-intake.status'))->assertNotFound();
        $this->withCookie((string) config('public-intake.submission_cookie'), str_repeat('x', 43));
        $this->postJson(route('public-intake.submit'), $payload)->assertNotFound();
        $this->assertDatabaseCount('public_patient_intakes', 1);
        $this->assertSame(1, AuditLog::query()->where('event', 'public_intake.submitted')->count());
    }

    public function test_expiry_rotation_inactive_branch_nonce_and_proxy_boundaries_fail_closed(): void
    {
        [$token, $session, $link] = $this->publicSession(includeLink: true);
        $link->forceFill(['expires_at' => now()->subSecond()])->save();
        $this->get(route('public-checkin.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branch', null)
                ->where('intakeSession', null)
                ->where('statusAvailable', false));
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertNotFound();
        $this->assertDatabaseCount('public_patient_intakes', 0);

        $director = $this->actor('director');
        $issued = app(PublicCheckInLinkService::class)->rotate($director, $link->refresh());
        $this->postJson(route('public-intake.exchange'), ['link_token' => $token])->assertNotFound();
        $exchange = $this->postJson(route('public-intake.exchange'), ['link_token' => $issued['rawToken']])->assertCreated();

        $newSession = $this->installPublicCookies($exchange);
        PublicIntakeSession::query()->where('nonce_digest', hash('sha256', $newSession['nonce']))
            ->update(['expires_at' => now()->subSecond()]);
        $this->postJson(route('public-intake.submit'), $this->payload($newSession))
            ->assertNotFound();

        $issued['link']->branch->forceFill(['is_active' => false])->save();
        $this->postJson(route('public-intake.exchange'), ['link_token' => $issued['rawToken']])->assertNotFound();

        $issued['link']->branch->forceFill(['is_active' => true])->save();
        for ($request = 1; $request <= 8; $request++) {
            $this->withHeaders(['X-Forwarded-For' => "198.51.100.{$request}"])
                ->postJson(route('public-intake.exchange'), ['link_token' => $issued['rawToken']])
                ->assertCreated();
        }
        $this->withHeaders(['X-Forwarded-For' => '198.51.100.200'])
            ->postJson(route('public-intake.exchange'), ['link_token' => $issued['rawToken']])
            ->assertTooManyRequests();
    }

    public function test_minor_requires_guardian_and_consent_and_guardian_submission_is_accepted_for_review(): void
    {
        [$token, $session] = $this->publicSession();
        $minor = $this->payload($session, ['date_of_birth' => now()->subYears(10)->format('Y-m-d')]);
        $this->postJson(route('public-intake.submit'), $minor)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('submission_type');

        $minor['consent_confirmed'] = false;
        $this->postJson(route('public-intake.submit'), $minor)
            ->assertUnprocessable()->assertJsonValidationErrors('consent_confirmed');

        $guardian = $minor;
        $guardian['submission_type'] = 'guardian';
        $guardian['guardian_name'] = 'Synthetic Guardian';
        $guardian['guardian_relationship'] = 'parent';
        $guardian['guardian_contact_number'] = '+60123456789';
        $guardian['guardian_attestation'] = true;
        $guardian['consent_confirmed'] = true;
        $this->postJson(route('public-intake.submit'), $guardian)->assertCreated();
        $this->assertDatabaseHas('public_patient_intakes', [
            'submission_type' => 'guardian',
            'privacy_notice_version' => config('public-intake.privacy_notice_version'),
        ]);
    }

    public function test_visit_purpose_and_complaint_are_required_while_duration_is_optional(): void
    {
        [, $session] = $this->publicSession();
        $invalid = $this->payload($session, [
            'visit_purpose' => '',
            'chief_complaint' => '',
            'complaint_duration' => null,
        ]);

        $this->postJson(route('public-intake.submit'), $invalid)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['visit_purpose', 'chief_complaint']);
        $this->assertDatabaseCount('public_patient_intakes', 0);

        $valid = $this->payload($session, ['complaint_duration' => null]);
        $this->postJson(route('public-intake.submit'), $valid)->assertCreated();
        $this->assertNull(PublicPatientIntake::query()->sole()->encrypted_payload['visit']['duration']);
    }

    public function test_authorized_staff_acceptance_atomically_creates_patient_visit_and_one_queue_entry(): void
    {
        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $this->assertSame(0, Visit::query()->where('branch_id', $this->branch->id)->count());

        $ca = $this->actor('ca');
        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($ca);
        $reason = app(VisitReasonService::class)->create($ca, 'Synthetic public intake review');

        $accept = [
            'lock_version' => $intake->lock_version,
            'idempotency_key' => (string) Str::uuid(),
            'resolution' => 'create',
            'patient_number' => null,
            'duplicate_override' => true,
            'assigned_doctor_user_id' => $doctor->id,
            'visit_reason_public_ids' => [$reason->public_id],
            'priority' => 'normal',
            'coverage_type' => 'self_pay',
            'panel_id' => null,
            'coverage_member_reference' => null,
            'coverage_verified' => true,
            'confirm_repeat' => false,
        ];
        $before = [Patient::count(), Visit::count(), QueueEntry::count()];
        $this->post(route('registration-review.accept', $intake->public_id), $accept)->assertRedirect();
        $this->assertSame([$before[0] + 1, $before[1] + 1, $before[2] + 1], [Patient::count(), Visit::count(), QueueEntry::count()]);

        $intake->refresh();
        $visit = Visit::query()->whereKey($intake->visit_id)->firstOrFail();
        $this->assertSame(PublicPatientIntake::STATUS_ACCEPTED, $intake->status);
        $this->assertNotNull($intake->patient_id);
        $this->assertNotNull($intake->visit_id);
        $this->assertNotNull($intake->queue_entry_id);
        $this->assertSame($ca->id, $intake->accepted_by_user_id);
        $this->assertSame('doctor_illness', $visit->intake_purpose);
        $this->assertSame('Synthetic fever and cough since yesterday', $visit->encrypted_presenting_information['chief_complaint']);
        $this->assertNotSame('Synthetic fever and cough since yesterday', $visit->visit_reason);
        $this->assertDatabaseHas('audit_logs', ['event' => 'public_intake.accepted', 'actor_user_id' => $ca->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'public_intake.review_started', 'actor_user_id' => $ca->id]);
        $this->assertStringNotContainsString(
            'Synthetic fever and cough since yesterday',
            AuditLog::query()->get()->pluck('metadata')->map(fn ($metadata) => json_encode($metadata))->implode('\n'),
        );
        $listing = app(PublicIntakeReviewService::class)->listing($ca);
        $this->assertSame(0, $listing['pendingCount']);
        $this->assertSame('reviewed', $listing['items'][0]['displayStatus']);
        $this->assertNotNull($listing['items'][0]['visitUrl']);

        $this->get(route('registration.index', ['tab' => 'qr-intake']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Registration/Index')
                ->where('qrIntakes.pendingCount', 0)
                ->where('qrIntakes.items.0.displayStatus', 'reviewed'));

        $this->post(route('registration-review.accept', $intake->public_id), $accept)->assertRedirect();
        $this->assertSame([$before[0] + 1, $before[1] + 1, $before[2] + 1], [Patient::count(), Visit::count(), QueueEntry::count()]);

        $changed = $accept;
        $changed['priority'] = 'urgent';
        $this->post(route('registration-review.accept', $intake->public_id), $changed)
            ->assertSessionHasErrors('idempotency_key');
        $this->assertSame([$before[0] + 1, $before[1] + 1, $before[2] + 1], [Patient::count(), Visit::count(), QueueEntry::count()]);

        $this->get(route('public-intake.status'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('status.state', 'accepted')
                ->where('status.queueNumber', 'A-001')
                ->where('status.queueState', 'waiting')
                ->where('status.firstName', fn ($name) => is_string($name) && $name !== '' && ! str_contains($name, ' '))
                ->missing('status.patientId')->missing('status.visitId'));
    }

    public function test_patient_and_visit_acceptance_failures_leave_no_partial_conversion(): void
    {
        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $reason = app(VisitReasonService::class)->create($ca, 'Synthetic rollback review');
        $before = [Patient::count(), Visit::count(), QueueEntry::count()];

        $match = [
            'lock_version' => $intake->lock_version,
            'idempotency_key' => (string) Str::uuid(),
            'resolution' => 'match',
            'patient_number' => 'KP-NOT-FOUND',
            'assigned_doctor_user_id' => $ca->id,
            'visit_reason_public_ids' => [$reason->public_id],
            'priority' => 'normal',
            'coverage_type' => 'self_pay',
            'coverage_verified' => true,
        ];
        $this->post(route('registration-review.accept', $intake->public_id), $match)->assertNotFound();
        $this->assertSame($before, [Patient::count(), Visit::count(), QueueEntry::count()]);
        $this->assertSame(PublicPatientIntake::STATUS_PENDING, $intake->refresh()->status);

        $create = $match;
        $create['idempotency_key'] = (string) Str::uuid();
        $create['resolution'] = 'create';
        $create['patient_number'] = null;
        $create['duplicate_override'] = true;
        $this->post(route('registration-review.accept', $intake->public_id), $create)
            ->assertSessionHasErrors('assigned_doctor_user_id');
        $this->assertSame($before, [Patient::count(), Visit::count(), QueueEntry::count()]);
        $this->assertSame(PublicPatientIntake::STATUS_PENDING, $intake->refresh()->status);
    }

    public function test_queue_failure_rolls_back_new_patient_and_visit(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL trigger-backed rollback test.');
        }

        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $ca = $this->actor('ca');
        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($ca);
        $reason = app(VisitReasonService::class)->create($ca, 'Synthetic queue rollback review');
        $before = [Patient::count(), Visit::count(), QueueEntry::count()];

        DB::unprepared(<<<'SQL'
CREATE FUNCTION q1b2_fail_queue_insert() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'synthetic queue insert failure';
END;
$$;
CREATE TRIGGER q1b2_fail_queue_insert BEFORE INSERT ON queue_entries
FOR EACH ROW EXECUTE FUNCTION q1b2_fail_queue_insert();
SQL);

        try {
            app(PublicIntakeReviewService::class)->accept($ca, $intake->public_id, [
                'lock_version' => $intake->lock_version,
                'idempotency_key' => (string) Str::uuid(),
                'resolution' => 'create',
                'patient_number' => null,
                'duplicate_override' => true,
                'assigned_doctor_user_id' => $doctor->id,
                'visit_reason_public_ids' => [$reason->public_id],
                'priority' => 'normal',
                'coverage_type' => 'self_pay',
                'panel_id' => null,
                'coverage_member_reference' => null,
                'coverage_verified' => true,
                'confirm_repeat' => false,
            ]);
            $this->fail('The synthetic queue insert failure was not raised.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('synthetic queue insert failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS q1b2_fail_queue_insert ON queue_entries; DROP FUNCTION IF EXISTS q1b2_fail_queue_insert()');
        }

        $this->assertSame($before, [Patient::count(), Visit::count(), QueueEntry::count()]);
        $this->assertSame(PublicPatientIntake::STATUS_PENDING, $intake->refresh()->status);
        $this->assertNull($intake->acceptance_idempotency_key);
    }

    public function test_rejection_correction_and_unauthorized_branch_leave_no_patient_visit_or_queue(): void
    {
        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $before = [Patient::count(), Visit::count(), QueueEntry::count()];

        $doctor = $this->actor('resident_doctor');
        $this->actingAs($doctor)->get(route('registration-review.show', $intake->public_id))->assertForbidden();

        $foreignBranch = Branch::query()->where('organisation_id', $this->organisation->id)
            ->whereKeyNot($this->branch->id)->firstOrFail();
        $ca = $this->actor('ca', $foreignBranch);
        $this->actingAs($ca);
        session([BranchAccessService::SESSION_KEY => $foreignBranch->id]);
        $this->get(route('registration-review.show', $intake->public_id))->assertNotFound();

        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);
        $this->post(route('registration-review.correction-required', $intake->public_id), ['lock_version' => 1])->assertRedirect();
        $intake->refresh();
        $this->post(route('registration-review.reject', $intake->public_id), [
            'lock_version' => $intake->lock_version,
            'category' => 'insufficient_information',
        ])->assertRedirect();

        $this->assertSame($before, [Patient::count(), Visit::count(), QueueEntry::count()]);
        $this->assertSame(PublicPatientIntake::STATUS_REJECTED, $intake->refresh()->status);
        $this->get(route('public-intake.status'))
            ->assertInertia(fn (Assert $page) => $page->where('status.state', 'rejected')->where('status.queueNumber', null));
    }

    public function test_staff_correction_changes_permitted_fields_but_preserves_consent_and_submitter_type(): void
    {
        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $originalConsent = $intake->encrypted_payload['consent'];

        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);
        $correction = $this->payload($session, [
            'lock_version' => $intake->lock_version,
            'full_name' => 'Corrected Synthetic Intake Person',
            'submission_type' => 'guardian',
            'guardian_name' => 'Crafted Guardian',
            'guardian_relationship' => 'parent',
            'guardian_contact_number' => '+60123456789',
            'guardian_attestation' => true,
            'privacy_notice_version' => 'crafted-version',
        ]);

        $this->patch(route('registration-review.correct', $intake->public_id), $correction)->assertRedirect();

        $intake->refresh();
        $this->assertSame('Corrected Synthetic Intake Person', $intake->encrypted_payload['patient']['full_name']);
        $this->assertSame('patient', $intake->encrypted_payload['submission_type']);
        $this->assertNull($intake->encrypted_payload['guardian']);
        $this->assertSame($originalConsent, $intake->encrypted_payload['consent']);
        $this->assertSame('patient', $intake->submission_type);
    }

    public function test_staff_correction_survives_a_privacy_notice_version_change_and_keeps_the_original_consent(): void
    {
        config(['public-intake.privacy_notice_version' => 'version-a']);
        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $this->assertSame('version-a', $intake->encrypted_payload['consent']['privacy_notice_version']);

        // The privacy notice changes after this Patient already consented and
        // submitted. Staff must still be able to correct the pending intake.
        config(['public-intake.privacy_notice_version' => 'version-b']);
        $correction = $this->payload($session, [
            'lock_version' => $intake->lock_version,
            'full_name' => 'Corrected After Version Change',
            'privacy_notice_version' => 'version-b',
        ]);

        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);
        $this->patch(route('registration-review.correct', $intake->public_id), $correction)
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        $intake->refresh();
        $this->assertSame('Corrected After Version Change', $intake->encrypted_payload['patient']['full_name']);
        $this->assertSame(
            'version-a',
            $intake->encrypted_payload['consent']['privacy_notice_version'],
            'A correction must never rewrite the Patient\'s originally consented privacy notice version.',
        );
    }

    public function test_failed_staff_correction_does_not_flash_clinical_intake_fields(): void
    {
        [, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);

        $this->from(route('registration-review.show', $intake->public_id))
            ->patch(route('registration-review.correct', $intake->public_id), $this->payload($session, [
                'lock_version' => $intake->lock_version,
                'full_name' => '',
                'visit_purpose' => 'pregnancy_check',
                'chief_complaint' => 'Synthetic sensitive correction text',
                'complaint_duration' => 'Synthetic duration',
            ]))
            ->assertRedirect(route('registration-review.show', $intake->public_id))
            ->assertSessionHasErrors('full_name')
            ->assertSessionMissing('_old_input.visit_purpose')
            ->assertSessionMissing('_old_input.chief_complaint')
            ->assertSessionMissing('_old_input.complaint_duration');
    }

    public function test_acceptance_rejects_idempotency_key_already_bound_to_another_visit(): void
    {
        [, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $reviewer = $this->actor('ca');
        $doctor = $this->actor('resident_doctor');
        $existingPatient = $this->patient($reviewer);
        $key = (string) Str::uuid();
        $this->register($reviewer, $existingPatient, [
            'idempotency_key' => $key,
            'visit_type' => 'consultation',
            'assigned_doctor_user_id' => $doctor->id,
            'visit_reason' => 'Synthetic unrelated registration',
        ]);
        $this->selectBranch($reviewer);
        $reason = app(VisitReasonService::class)->create($reviewer, 'Synthetic intake collision review');
        $before = [Patient::count(), Visit::count(), QueueEntry::count()];

        $this->post(route('registration-review.accept', $intake->public_id), [
            'lock_version' => $intake->lock_version,
            'idempotency_key' => $key,
            'resolution' => 'create',
            'patient_number' => null,
            'duplicate_override' => true,
            'assigned_doctor_user_id' => $doctor->id,
            'visit_reason_public_ids' => [$reason->public_id],
            'priority' => 'normal',
            'coverage_type' => 'self_pay',
            'coverage_verified' => true,
            'confirm_repeat' => false,
        ])->assertSessionHasErrors('idempotency_key');

        $this->assertSame($before, [Patient::count(), Visit::count(), QueueEntry::count()]);
        $this->assertSame(PublicPatientIntake::STATUS_PENDING, $intake->refresh()->status);
        $this->assertNull($intake->patient_id);
        $this->assertNull($intake->visit_id);
        $this->assertNull($intake->queue_entry_id);
    }

    public function test_cleanup_expires_and_purges_payload_idempotently(): void
    {
        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $intake->forceFill(['expires_at' => now()->subDay(), 'payload_purge_at' => now()->subDay()])->save();

        $this->artisan('public-intakes:cleanup')->assertSuccessful();
        $intake->refresh();
        $this->assertSame(PublicPatientIntake::STATUS_EXPIRED, $intake->status);
        $this->assertNull($intake->encrypted_payload);
        $this->assertNotNull($intake->payload_purged_at);
        $this->assertSame(1, AuditLog::query()->where('event', 'public_intake.expired')->count());
        $this->assertSame(1, AuditLog::query()->where('event', 'public_intake.payload_purged')->count());

        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);
        $listing = app(PublicIntakeReviewService::class)->listing($reviewer);
        $this->assertSame('data_purged', $listing['items'][0]['displayStatus']);
        $this->assertNull($listing['items'][0]['summary']);
        $this->assertFalse($listing['items'][0]['canVerify']);

        $this->artisan('public-intakes:cleanup')->assertSuccessful();
        $this->assertSame(1, AuditLog::query()->where('event', 'public_intake.expired')->count());
        $this->assertSame(1, AuditLog::query()->where('event', 'public_intake.payload_purged')->count());
    }

    public function test_cleanup_is_scheduled_daily_without_overlap_or_multi_server_duplication(): void
    {
        $events = app(Schedule::class)->events();
        $event = collect($events)->first(
            fn ($event) => str_contains($event->command ?? '', 'public-intakes:cleanup'),
        );

        $this->assertNotNull($event, 'public-intakes:cleanup must be registered on the schedule.');
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertNotNull($event->mutex, 'onOneServer() must be set so a multi-server deployment runs this once.');
    }

    public function test_cleanup_prunes_only_expired_and_unreferenced_public_intake_sessions(): void
    {
        // (1) Abandoned: exchanged, never submitted, now expired — prunable.
        [$token] = $this->publicSession();
        $exchange = function () use ($token): array {
            $this->withServerVariables(['REMOTE_ADDR' => '198.18.0.'.self::$publicIpSequence++]);

            return $this->installPublicCookies(
                $this->postJson(route('public-intake.exchange'), ['link_token' => $token])->assertCreated(),
            );
        };
        $prunableId = PublicIntakeSession::query()->sole()->id;
        PublicIntakeSession::query()->whereKey($prunableId)->update(['expires_at' => now()->subMinutes(5)]);

        // (2) Referenced: exchanged, submitted (has an intake), also expired —
        // must never be pruned, matching the FK's restrictOnDelete() safety net.
        $referencedSession = $exchange();
        $this->postJson(route('public-intake.submit'), $this->payload($referencedSession, [
            'identifier_value' => 'SYNQ1B2-KEEP-REFERENCED',
        ]))->assertCreated();
        $referencedId = PublicIntakeSession::query()->where('id', '!=', $prunableId)->sole()->id;
        PublicIntakeSession::query()->whereKey($referencedId)->update(['expires_at' => now()->subMinutes(5)]);

        // (3) Fresh: exchanged, never submitted, but not yet expired — kept.
        $exchange();
        $freshId = PublicIntakeSession::query()
            ->where('id', '!=', $prunableId)->where('id', '!=', $referencedId)->sole()->id;

        $this->assertSame(3, PublicIntakeSession::query()->count());
        $this->artisan('public-intakes:cleanup')->assertSuccessful();

        $this->assertSame(2, PublicIntakeSession::query()->count());
        $this->assertDatabaseMissing('public_intake_sessions', ['id' => $prunableId]);
        $this->assertDatabaseHas('public_intake_sessions', ['id' => $referencedId]);
        $this->assertDatabaseHas('public_intake_sessions', ['id' => $freshId]);
        $this->assertSame(1, AuditLog::query()->where('event', 'public_intake.session_pruned')->count());

        // Idempotent: nothing left to prune, and no duplicate audit trail.
        $this->artisan('public-intakes:cleanup')->assertSuccessful();
        $this->assertSame(2, PublicIntakeSession::query()->count());
        $this->assertSame(1, AuditLog::query()->where('event', 'public_intake.session_pruned')->count());
    }

    public function test_qr_intake_listing_is_branch_scoped_pending_first_and_fifo(): void
    {
        [$token, $firstSession] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($firstSession, [
            'identifier_value' => 'SYNQ1B2-FIRST',
        ]))->assertCreated();
        $first = PublicPatientIntake::query()->sole();
        $first->forceFill(['submitted_at' => now()->subMinutes(5)])->save();

        $this->withServerVariables(['REMOTE_ADDR' => '198.18.0.'.self::$publicIpSequence++]);
        $secondSession = $this->installPublicCookies(
            $this->postJson(route('public-intake.exchange'), ['link_token' => $token])->assertCreated(),
        );
        $this->postJson(route('public-intake.submit'), $this->payload($secondSession, [
            'identifier_value' => 'SYNQ1B2-SECOND',
        ]))->assertCreated();
        $second = PublicPatientIntake::query()->latest('id')->firstOrFail();

        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);
        app(PublicIntakeReviewService::class)->reject(
            $reviewer,
            $second->public_id,
            $second->lock_version,
            'insufficient_information',
        );

        $listing = app(PublicIntakeReviewService::class)->listing($reviewer);
        $this->assertSame(1, $listing['pendingCount']);
        $this->assertSame($first->public_id, $listing['items'][0]['publicId']);
        $this->assertSame('pending', $listing['items'][0]['displayStatus']);
        $this->assertSame(36, $listing['items'][0]['summary']['age']);
        $this->assertSame($second->public_id, $listing['items'][1]['publicId']);
        $this->assertSame('rejected', $listing['items'][1]['displayStatus']);
    }

    public function test_qr_intake_listing_query_count_does_not_grow_with_pending_intake_count(): void
    {
        [$token] = $this->publicSession();
        $submit = function (string $suffix) use ($token): void {
            $this->withServerVariables(['REMOTE_ADDR' => '198.18.0.'.self::$publicIpSequence++]);
            $session = $this->installPublicCookies(
                $this->postJson(route('public-intake.exchange'), ['link_token' => $token])->assertCreated(),
            );
            $this->postJson(route('public-intake.submit'), $this->payload($session, [
                'identifier_value' => 'SYNQ1B2-PERF-'.$suffix,
            ]))->assertCreated();
        };
        foreach (range(1, 5) as $i) {
            $submit('a'.$i);
        }

        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);
        // Warm up one-time per-request costs (e.g. permission-cache hydration)
        // that are unrelated to row count, so the comparison below isolates only
        // the cost that actually scales with the number of intakes.
        app(PublicIntakeReviewService::class)->listing($reviewer);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $small = app(PublicIntakeReviewService::class)->listing($reviewer);
        $smallQueryCount = count(DB::getQueryLog());
        $this->assertSame(5, $small['pendingCount']);

        foreach (range(1, 45) as $i) {
            $submit('b'.$i);
        }
        DB::flushQueryLog();
        $large = app(PublicIntakeReviewService::class)->listing($reviewer);
        $largeQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(50, $large['pendingCount']);

        $this->assertSame(
            $smallQueryCount,
            $largeQueryCount,
            "Query count grew from {$smallQueryCount} (5 pending intakes) to {$largeQueryCount} (50 pending intakes); the QR intake listing must not query per row (R1-05).",
        );
    }

    public function test_qr_intake_listing_paginates_history_but_never_the_pending_queue(): void
    {
        [$token] = $this->publicSession();
        $submit = function (string $suffix) use ($token): void {
            $this->withServerVariables(['REMOTE_ADDR' => '198.18.0.'.self::$publicIpSequence++]);
            $session = $this->installPublicCookies(
                $this->postJson(route('public-intake.exchange'), ['link_token' => $token])->assertCreated(),
            );
            $this->postJson(route('public-intake.submit'), $this->payload($session, [
                'identifier_value' => 'SYNQ1B2-HIST-'.$suffix,
            ]))->assertCreated();
        };
        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);

        foreach (range(1, 3) as $i) {
            $submit('pending'.$i);
        }
        foreach (range(1, 30) as $i) {
            $submit('rej'.$i);
            $rejected = PublicPatientIntake::query()->latest('id')->firstOrFail();
            app(PublicIntakeReviewService::class)->reject($reviewer, $rejected->public_id, $rejected->lock_version, 'insufficient_information');
        }

        $firstPage = app(PublicIntakeReviewService::class)->listing($reviewer, 1);
        $this->assertSame(3, $firstPage['pendingCount']);
        $this->assertSame(30, $firstPage['history']['total']);
        $this->assertSame(1, $firstPage['history']['currentPage']);
        $this->assertSame(2, $firstPage['history']['lastPage']);
        // Every pending row plus one full history page: the pending queue is
        // never truncated by pagination, only the history tier is.
        $this->assertCount(3 + 25, $firstPage['items']);
        $this->assertSame(
            ['pending', 'pending', 'pending'],
            array_column(array_slice($firstPage['items'], 0, 3), 'displayStatus'),
        );

        $secondPage = app(PublicIntakeReviewService::class)->listing($reviewer, 2);
        $this->assertSame(3, $secondPage['pendingCount']);
        $this->assertSame(2, $secondPage['history']['currentPage']);
        $this->assertCount(3 + 5, $secondPage['items']);
    }

    public function test_qr_intake_listing_shows_no_age_for_an_implausible_stored_date_of_birth(): void
    {
        [, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();

        // Simulates legacy/synthetic data whose stored date of birth predates or
        // bypassed submission validation (`date_format:Y-m-d`, `before_or_equal:today`).
        // The public submission path already rejects this at the edge; this proves
        // the review listing is also defensive about what is already on record.
        $payload = $intake->encrypted_payload;
        data_set($payload, 'patient.date_of_birth', '2023');
        $intake->forceFill(['encrypted_payload' => $payload])->save();

        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);
        $listing = app(PublicIntakeReviewService::class)->listing($reviewer);
        $this->assertNull($listing['items'][0]['summary']['age']);

        data_set($payload, 'patient.date_of_birth', now()->addYear()->toDateString());
        $intake->forceFill(['encrypted_payload' => $payload])->save();
        $listing = app(PublicIntakeReviewService::class)->listing($reviewer);
        $this->assertNull($listing['items'][0]['summary']['age']);

        data_set($payload, 'patient.date_of_birth', now()->subYears(131)->toDateString());
        $intake->forceFill(['encrypted_payload' => $payload])->save();
        $listing = app(PublicIntakeReviewService::class)->listing($reviewer);
        $this->assertNull($listing['items'][0]['summary']['age']);
    }

    /**
     * A lenient date parser reads text such as '2023' as a clock time (20:23 today), so a stored
     * value that is not a Y-m-d date can look like a valid age depending on the hour. The clock is
     * frozen on both sides of that hour so the result can never depend on when the suite runs.
     */
    public function test_a_malformed_stored_date_of_birth_never_yields_an_age_at_any_time_of_day(): void
    {
        [, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();

        // Freeze before creating the actor so the branch assignment's
        // valid_from (real now()->subDay() at creation time) is anchored to
        // the same frozen day as the assertions below, not to whatever day
        // the suite actually runs on.
        Carbon::setTestNow(Carbon::parse('2026-09-26 00:00:00', 'UTC'));
        $reviewer = $this->actor('ca');
        $this->selectBranch($reviewer);
        Carbon::setTestNow();

        $ageWhen = function (string $storedDateOfBirth, string $frozenAtUtc) use ($intake, $reviewer): ?int {
            $payload = $intake->encrypted_payload;
            data_set($payload, 'patient.date_of_birth', $storedDateOfBirth);
            $intake->forceFill(['encrypted_payload' => $payload])->save();

            Carbon::setTestNow(Carbon::parse($frozenAtUtc, 'UTC'));

            try {
                return app(PublicIntakeReviewService::class)->listing($reviewer)['items'][0]['summary']['age'];
            } finally {
                Carbon::setTestNow();
            }
        };

        $malformed = [
            '2023', '2026', '1230', '0930', '20', 'today', 'tomorrow', 'not a date',
            '2023-9-5', '2000-02-30', '1990-01-01 10:00', ' 1990-01-01', '1990/01/01',
        ];

        // 21:00 UTC is inside the hours in which the lenient parser misread '2023' as already past;
        // 20:22 and 10:00 are before it. 20:24 and 00:01 sit either side of the boundary.
        foreach (['2026-09-26 21:00:00', '2026-09-26 20:24:00', '2026-09-26 20:22:00', '2026-09-26 10:00:00', '2026-09-26 00:01:00'] as $frozenAt) {
            foreach ($malformed as $stored) {
                $this->assertNull($ageWhen($stored, $frozenAt), "'{$stored}' must be unavailable at {$frozenAt}");
            }

            $this->assertSame(36, $ageWhen('1990-01-01', $frozenAt), "well-formed date at {$frozenAt}");
            $this->assertSame(0, $ageWhen('2026-09-26', $frozenAt), "born today at {$frozenAt}");
            $this->assertNull($ageWhen('2026-09-27', $frozenAt), "born tomorrow at {$frozenAt}");
        }
    }

    public function test_feature_flag_disables_public_intake_outside_the_workflow(): void
    {
        [$token] = $this->publicSession();
        config()->set('public-intake.enabled', false);
        $this->get(route('public-checkin.show'))->assertNotFound();
        $this->postJson(route('public-intake.exchange'), ['link_token' => $token])->assertNotFound();
    }

    /** @return array{0: string, 1: array<string, mixed>, 2?: PublicCheckInLink} */
    public function test_a_medicine_only_intake_joins_the_otc_list_and_the_phone_shows_the_b_number_and_the_call(): void
    {
        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session, [
            'visit_kind' => 'otc', 'visit_purpose' => null, 'chief_complaint' => null, 'complaint_duration' => null,
        ]))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $accept = [
            'lock_version' => $intake->lock_version, 'idempotency_key' => (string) Str::uuid(), 'resolution' => 'create',
            'duplicate_override' => true, 'priority' => 'normal', 'coverage_type' => 'self_pay', 'coverage_verified' => true,
        ];

        $this->post(route('registration-review.accept', $intake->public_id), $accept)->assertSessionHasNoErrors();

        $intake->refresh();
        $visit = Visit::query()->whereKey($intake->visit_id)->firstOrFail();
        $this->assertSame('otc', $visit->visit_type);
        $this->assertNull($visit->assigned_doctor_user_id);
        $this->assertNull($intake->queue_entry_id);
        $this->assertNotNull($intake->otc_queue_entry_id);
        $this->assertSame(0, QueueEntry::query()->count(), 'no consultation queue entry');
        $this->get(route('public-intake.status'))->assertInertia(fn (Assert $page) => $page
            ->where('status.visitKind', 'otc')->where('status.queueNumber', 'B-001')
            ->where('status.queueState', 'waiting')->where('status.called', false));

        app(RoomCallService::class)->callOtcToDispensary($ca, $visit, null, ['expected_branch_id' => $this->branch->id]);

        $this->get(route('public-intake.status'))->assertInertia(fn (Assert $page) => $page
            ->where('status.called', true)->where('status.queueNumber', 'B-001'));
        $this->post(route('registration-review.accept', $intake->public_id), $accept)->assertSessionHasNoErrors();
        $this->assertSame(1, Visit::query()->where('visit_type', 'otc')->count(), 'a retry does not register twice');
    }

    public function test_a_consultation_intake_still_needs_a_doctor_and_reason_at_acceptance(): void
    {
        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $this->selectBranch($this->actor('ca'));

        $this->post(route('registration-review.accept', $intake->public_id), [
            'lock_version' => $intake->lock_version, 'idempotency_key' => (string) Str::uuid(), 'resolution' => 'create',
            'duplicate_override' => true, 'priority' => 'normal', 'coverage_type' => 'self_pay', 'coverage_verified' => true,
        ])->assertSessionHasErrors('assigned_doctor_user_id');
        $this->assertSame(0, Visit::query()->count());
    }

    public function test_auto_doctor_and_the_purpose_reason_are_used_when_the_ca_leaves_them(): void
    {
        // Rebuild page 5 (owner, 22 Dec 2026): "Auto (recommended)" and no reason picker, as in the prototype.
        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($this->actor('ca'));

        $this->post(route('registration-review.accept', $intake->public_id), [
            'lock_version' => $intake->lock_version, 'idempotency_key' => (string) Str::uuid(), 'resolution' => 'create',
            'duplicate_override' => true, 'priority' => 'normal', 'coverage_type' => 'self_pay', 'coverage_verified' => true,
            'assigned_doctor_user_id' => '', 'visit_reason_public_ids' => [],
        ])->assertSessionHasNoErrors();

        $visit = Visit::query()->sole();
        $this->assertSame($doctor->id, $visit->assigned_doctor_user_id);
        $this->assertSame('See a doctor / illness', app(VisitReasonService::class)->presentation($visit)['primary']);
    }

    public function test_the_typed_fix_note_reaches_the_patient_and_never_the_audit(): void
    {
        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session))->assertCreated();
        $intake = PublicPatientIntake::query()->sole();
        $this->selectBranch($this->actor('ca'));

        $this->post(route('registration-review.correction-required', $intake->public_id), [
            'lock_version' => 1, 'note' => 'Synthetic: type your full IC number',
        ])->assertRedirect();
        $this->assertSame('Synthetic: type your full IC number', $intake->refresh()->review_note);
        $this->get(route('public-intake.status'))
            ->assertInertia(fn (Assert $page) => $page->where('status.state', 'correction_required')->where('status.note', 'Synthetic: type your full IC number'));

        $this->post(route('registration-review.reject', $intake->public_id), [
            'lock_version' => $intake->lock_version, 'category' => 'other_controlled', 'note' => 'Synthetic: came to the counter instead',
        ])->assertRedirect();
        $this->assertSame('Synthetic: came to the counter instead', $intake->refresh()->review_note);
        $this->assertStringNotContainsString('Synthetic:', AuditLog::query()->get()->pluck('metadata')->map(fn ($m) => json_encode($m))->implode("\n"));
    }

    public function test_a_consultation_intake_still_requires_purpose_and_complaint(): void
    {
        [$token, $session] = $this->publicSession();
        $this->postJson(route('public-intake.submit'), $this->payload($session, [
            'visit_kind' => 'consultation', 'visit_purpose' => null, 'chief_complaint' => null,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['visit_purpose', 'chief_complaint']);
    }

    private function publicSession(bool $includeLink = false): array
    {
        $director = $this->actor('director');
        $issued = app(PublicCheckInLinkService::class)->issue($director, $this->branch, 'Q1-B2 test');
        $this->withServerVariables(['REMOTE_ADDR' => '198.18.0.'.self::$publicIpSequence++]);
        $response = $this->postJson(route('public-intake.exchange'), ['link_token' => $issued['rawToken']])->assertCreated();
        $session = $this->installPublicCookies($response);

        return $includeLink
            ? [$issued['rawToken'], $session, $issued['link']]
            : [$issued['rawToken'], $session];
    }

    /** @return array<string, mixed> */
    private function installPublicCookies(TestResponse $response): array
    {
        $submissionName = (string) config('public-intake.submission_cookie');
        $statusName = (string) config('public-intake.status_cookie');
        $submissionCookie = $response->getCookie($submissionName);
        $statusCookie = $response->getCookie($statusName);
        $this->assertNotNull($submissionCookie);
        $this->assertNotNull($statusCookie);
        $this->assertTrue($submissionCookie->isHttpOnly());
        $this->assertTrue($statusCookie->isHttpOnly());
        $this->assertSame('lax', $submissionCookie->getSameSite());
        $this->assertSame('lax', $statusCookie->getSameSite());

        $nonce = $submissionCookie->getValue();
        $statusReceipt = $statusCookie->getValue();
        $this->withCookies([
            $submissionName => $nonce,
            $statusName => $statusReceipt,
        ])->withCredentials();

        return [
            ...$response->json(),
            'nonce' => $nonce,
            'statusReceipt' => $statusReceipt,
        ];
    }

    /** @param array<string, mixed> $session
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $session, array $overrides = []): array
    {
        return [
            'submission_type' => 'patient',
            'full_name' => 'Synthetic Intake Person',
            'date_of_birth' => '1990-01-01',
            'sex' => 'unknown',
            'nationality_code' => 'MY',
            'mobile_phone' => '+60123456789',
            'phone_country' => 'MY',
            'identifier_type' => 'passport',
            'identifier_value' => 'SYNQ1B2'.Str::upper(Str::random(8)),
            'identifier_issuing_country_code' => 'MY',
            'visit_purpose' => 'doctor_illness',
            'chief_complaint' => 'Synthetic fever and cough since yesterday',
            'complaint_duration' => 'One day',
            'coverage_type' => 'self_pay',
            'panel_id' => null,
            'coverage_member_reference' => null,
            'guardian_name' => null,
            'guardian_relationship' => null,
            'guardian_contact_number' => null,
            'guardian_attestation' => false,
            'consent_confirmed' => true,
            'privacy_notice_version' => config('public-intake.privacy_notice_version'),
            ...$overrides,
        ];
    }
}
