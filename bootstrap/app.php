<?php

use App\Domain\Audit\AuditRecorder;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\ForgetApprovalCounts;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventSensitiveResponseCaching;
use App\Http\Middleware\RefuseCrossSiteOpen;
use App\Http\Middleware\RequireAnyPermission;
use App\Http\Middleware\ReturnToApprovals;
use App\Http\Middleware\RouteIsolatedThrottle;
use App\Http\Middleware\ValidatePublicIntakeProxy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\TokenMismatchException;
use Laravel\Passport\Exceptions\InvalidAuthTokenException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Preserve raw contact/IC input until domain validation rejects control characters.
        $middleware->trimStrings(except: [fn (Request $request): bool => $request->is('website/releases', 'website/releases/*', 'website/little-shield', 'website/services', 'website/services/*', 'website/service-categories', 'website/service-categories/*', 'website/promotions', 'website/promotions/*', 'website/activities', 'website/activities/*', 'website/faqs', 'website/faqs/*'), 'mobile_phone', 'quick_patient.mobile_phone', 'value', 'identifiers.*.value', 'quick_patient.identifiers.*.value']);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'kpone_public_intake_exchange_attempt']);

        $middleware->web(append: [
            EnsureActiveUser::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            ReturnToApprovals::class,
        ]);

        $middleware->alias([
            'throttle' => RouteIsolatedThrottle::class,
            'permission' => RequireAnyPermission::class,
            'sensitive.no-store' => PreventSensitiveResponseCaching::class,
            'approvals.forget' => ForgetApprovalCounts::class,
            'public-intake.proxy' => ValidatePublicIntakeProxy::class,
            'same-origin.open' => RefuseCrossSiteOpen::class,
        ]);

        $middleware->prependToPriorityList(SubstituteBindings::class, RequireAnyPermission::class);
        $middleware->prependToPriorityList(RequireAnyPermission::class, EnsureActiveUser::class);
        // Before the permission check, which records authorization.denied: a refused cross-site open writes nothing.
        $middleware->prependToPriorityList(RequireAnyPermission::class, RefuseCrossSiteOpen::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash([
            'password',
            // TRI-1b: triage and vitals readings are clinical values and never flashed into the session
            'systolic_bp', 'diastolic_bp', 'pulse_bpm', 'temperature_celsius', 'spo2_percent', 'weight_kg', 'height_cm',
            'file_password', // PDPA 14: the password of a downloaded payroll file is never flashed
            'file_password_confirmation',
            'clock_position', // HR-16a: a person's position at a press is never flashed
            'capture_token', // HR-PHOTO: a one-press camera token is never flashed
            'ratings',
            'comment',
            'allegation',
            'description',
            'outcome',
            'reply',
            'password_confirmation',
            'current_password',
            'patient_query',
            'query',
            'value',
            'identifiers',
            'full_name',
            'body',
            'details', // HR-10a: the paragraph of a warning or show-cause letter (Suresh, M1)
            'title',
            'date_of_birth',
            'sex',
            'nationality_code',
            'mobile_phone',
            'email',
            'address_line_1',
            'address_line_2',
            'postcode',
            'city',
            'state',
            'country_code',
            'visit_reason',
            'visit_purpose',
            'chief_complaint',
            'complaint_duration',
            'cancellation_reason',
            'coverage_member_reference',
            'patient_number',
            'submission_type',
            'guardian_name',
            'guardian_relationship',
            'guardian_contact_number',
            'guardian_attestation',
            'consent_confirmed',
            'privacy_notice_version',
            'link_token',
            'identifier_type',
            'identifier_value',
            'identifier_issuing_country_code',
            'nonce',
            'status_receipt',
            'idempotency_key',
            'quick_patient',
            'queue_query',
            // HR-4a staff files: never flash identity, personal or bank values back into the session.
            'identity_kind',
            'identity_number',
            'passport_country',
            'legal_name',
            'preferred_name',
            'nationality',
            'personal_phone',
            'emergency_contact',
            'address',
            'bank_name',
            'holder',
            'account',
            'note',
            'phone',
            'display_name',
            'clinical_note',
            'vitals',
            'diagnoses',
            'diagnosis_text',
            'diagnosis_code',
            'code_system',
            'allergies',
            'allergy_profile',
            'allergen_text',
            'category',
            'reaction_text',
            'severity',
            'no_known_allergies',
            'problems',
            'condition_text',
            'condition_code',
            'onset_date',
            'resolved_date',
            'treatment_plan',
            'medicines',
            'services',
            'dosage',
            'frequency',
            'duration',
            'route',
            'administration_instruction',
            'indication',
            'precaution',
            'clinical_instruction',
            'quantity_ordered',
            'dispensary',
            'quantity_dispensed',
            'allocations',
            'batch_public_id',
            'batch_number',
            'expiry_date',
            'inventory',
            'service_deliveries',
            'billing',
            'payment',
            'payments',
            'amount_sen',
            'reference',
            // HR-5a: a health item's Done or Not done and its date, and credential dates, are never flashed back.
            'health',
            'issued_on',
            'expires_on',
            'issuing_body',
            // HR-6: a staff claim's purpose is encrypted at rest and never flashed (Suresh, S2).
            'purpose',
            // HR-7a: a pay profile's salary and allowances are never flashed into the session (Suresh, S3).
            'rate',
            'items',
            // HR-7b: a person's MTD figure and a manual line amount are never flashed (Suresh, S3).
            'mtd',
            'amount',
            // HR-7d: a person's tax category, children and disability are personal data, never flashed (Suresh, M3).
            'mtd_category',
            'mtd_children',
            'mtd_disabled_self',
            'mtd_disabled_spouse',
            'member_reference',
            'reason',
            'coverage',
            'deferment',
            'invoice',
        ]);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // CN-1: a stale connector consent (the tab was left open, the session ended or the token no longer matches) shows one
        // plain page instead of a fault. Only a stale token or CSRF mismatch on the consent's own Allow and Cancel posts; every other failure keeps its own page.
        $exceptions->render(function (Throwable $exception, Request $request) {
            if ($request->is('oauth/authorize') && in_array($request->method(), ['POST', 'DELETE'], true)
                && ($exception instanceof InvalidAuthTokenException || $exception instanceof TokenMismatchException
                    || $exception->getPrevious() instanceof InvalidAuthTokenException || $exception->getPrevious() instanceof TokenMismatchException)) {
                return response()->view('connector.expired', [], 419)->header('Cache-Control', 'no-store');
            }

            return null;
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) {
            app(AuditRecorder::class)->record('authorization.denied', $request->user(), [
                'route' => $request->route()?->getName(),
                'method' => $request->method(),
            ], $request->user());

            return null;
        });
    })->create();
