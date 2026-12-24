<?php

namespace App\Domain\Patient\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Patient\Models\Patient;
use App\Domain\Patient\Models\PatientIdentifier;
use App\Domain\Patient\Models\PublicIntakeSession;
use App\Domain\Patient\Models\PublicPatientIntake;
use App\Domain\Queue\Models\OtcQueueEntry;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\Services\OtcQueueService;
use App\Domain\Queue\Services\QueueEntryService;
use App\Domain\Shared\PrintedPhone;
use App\Domain\Visit\Assignment\DoctorAssignmentService;
use App\Domain\Visit\Models\Panel;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitDoctorEligibilityService;
use App\Domain\Visit\Services\VisitReasonService;
use App\Domain\Visit\Services\VisitRegistrationService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PublicIntakeReviewService
{
    /** The visit reason used when the CA picks none: the form's purpose, in the staff screens' English words. */
    private const PURPOSE_REASONS = [
        'doctor_illness' => 'See a doctor / illness',
        'pregnancy_check' => 'Pregnancy check',
        'scan' => 'Scan',
        'vaccination' => 'Vaccination',
        'medical_checkup' => 'Medical check-up',
        'procedure' => 'Procedure',
        'other' => 'Other',
    ];

    public function __construct(
        private BranchAccessService $branches,
        private PublicIntakePayloadValidator $payloads,
        private PublicPatientIntakeService $publicIntakes,
        private PatientIdentityService $identity,
        private PatientAdministrationService $patients,
        private VisitRegistrationService $visits,
        private QueueEntryService $queue,
        private OtcQueueService $otcQueue,
        private AuditRecorder $audit,
    ) {}

    public const REVIEWABLE_STATUSES = [
        PublicPatientIntake::STATUS_PENDING,
        PublicPatientIntake::STATUS_UNDER_REVIEW,
        PublicPatientIntake::STATUS_CORRECTION_REQUIRED,
    ];

    private const HISTORY_PER_PAGE = 25;

    /**
     * Every reviewable (pending/under_review/correction_required) intake is always
     * returned in full, FIFO order — that queue must never be hidden by pagination.
     * Reviewed/rejected/expired/purged rows are the "history" tier and are paginated,
     * since that set is unbounded and can grow indefinitely. Each visible pending row
     * is one query plus this fixed set of eager loads; nothing scales per row, so the
     * query count stays constant as the branch's intake history grows.
     *
     * @return array<string, mixed>
     */
    public function listing(User $actor, int $historyPage = 1): array
    {
        $branch = $this->authorizedBranch($actor);
        $base = fn () => PublicPatientIntake::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->with('visit:id,organisation_id,branch_id,visit_number');

        $pending = $base()
            ->whereIn('status', self::REVIEWABLE_STATUSES)
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get();
        $history = $base()
            ->whereNotIn('status', self::REVIEWABLE_STATUSES)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(self::HISTORY_PER_PAGE, page: max(1, $historyPage));

        // The coverage the patient chose, named once per page (owner, 22 Dec 2026: a Coverage column as in the prototype).
        $panelNames = Panel::query()->where('organisation_id', $actor->organisation_id)
            ->whereIn('id', $pending->concat($history->items())->map(fn (PublicPatientIntake $intake) => data_get(Arr::wrap($intake->encrypted_payload), 'coverage.panel_id'))->filter()->unique()->values())
            ->pluck('name', 'id');
        $row = fn (PublicPatientIntake $intake): array => [
            'publicId' => $intake->public_id,
            'status' => $intake->status,
            'displayStatus' => $intake->payload_purged_at !== null ? 'data_purged' : match ($intake->status) {
                PublicPatientIntake::STATUS_ACCEPTED => 'reviewed',
                PublicPatientIntake::STATUS_PENDING,
                PublicPatientIntake::STATUS_UNDER_REVIEW,
                PublicPatientIntake::STATUS_CORRECTION_REQUIRED => 'pending',
                default => $intake->status,
            },
            'submissionType' => $intake->submission_type,
            'summary' => $intake->encrypted_payload === null ? null : [...$this->summary($intake), 'coverage' => $this->coverageLabel($intake, $panelNames)],
            'submittedAt' => $intake->submitted_at->toIso8601String(),
            'expiresAt' => $intake->expires_at->toIso8601String(),
            'lockVersion' => $intake->lock_version,
            'canVerify' => in_array($intake->status, self::REVIEWABLE_STATUSES, true)
                && $intake->encrypted_payload !== null,
            'visitUrl' => $intake->visit && Gate::forUser($actor)->allows('view', $intake->visit)
                ? route('visits.show', $intake->visit) : null,
        ];

        return [
            'branch' => $branch->only(['id', 'code', 'name']),
            'pendingCount' => $pending->count(),
            'items' => $pending->map($row)
                ->concat($history->getCollection()->map($row))
                ->values()->all(),
            'history' => [
                'total' => $history->total(),
                'currentPage' => $history->currentPage(),
                'lastPage' => $history->lastPage(),
            ],
        ];
    }

    /**
     * Authorizes access to the branch's review workspace without building the
     * (potentially large) listing — used by routes that only need to gate access
     * before redirecting elsewhere (R1-05).
     */
    public function authorizeReview(User $actor): void
    {
        $this->authorizedBranch($actor);
    }

    /** @return array<string, mixed> */
    public function detail(User $actor, string $publicId): array
    {
        $intake = $this->scoped($actor, $publicId);
        abort_if($intake->encrypted_payload === null, 410);
        $payload = Arr::wrap($intake->encrypted_payload);

        return [
            'publicId' => $intake->public_id,
            'status' => $intake->status,
            'submissionType' => $intake->submission_type,
            'privacyNoticeVersion' => $intake->privacy_notice_version,
            'consentedAt' => $intake->consented_at->toIso8601String(),
            'submittedAt' => $intake->submitted_at->toIso8601String(),
            'lockVersion' => $intake->lock_version,
            'collectContactDetails' => app(PublicPatientIntakeService::class)->collectsContactDetails(PublicIntakeSession::query()->findOrFail($intake->public_intake_session_id)),
            'fields' => $this->payloads->editableFields($payload),
            'duplicateCandidates' => $this->duplicateCandidates($actor, $payload),
        ];
    }

    /** Read only the selected Patient after an explicit match choice, never a search result.
     * @return array{patientNumber:string,guardian:array<string,mixed>|null}
     */
    public function guardianForMatch(User $actor, string $publicId, string $patientNumber): array
    {
        $actor = $actor->fresh()?->load(['roles.permissions', 'permissions']);
        abort_unless($actor !== null && $actor->is_active, 403);
        $intake = $this->scoped($actor, $publicId);
        abort_unless($intake->submission_type === 'guardian' && $intake->encrypted_payload !== null && $intake->expires_at->isFuture(), 410);
        $patient = Patient::query()->where('organisation_id', $actor->organisation_id)->where('patient_number', $patientNumber)->firstOrFail();
        Gate::forUser($actor)->authorize('view', $patient);

        return ['patientNumber' => $patient->patient_number, 'guardian' => app(PatientGuardianService::class)->contact($patient)];
    }

    public function startReview(User $actor, string $publicId, int $expectedVersion): PublicPatientIntake
    {
        return $this->transition($actor, $publicId, $expectedVersion, function (PublicPatientIntake $intake) use ($actor): void {
            if (! in_array($intake->status, [PublicPatientIntake::STATUS_PENDING, PublicPatientIntake::STATUS_CORRECTION_REQUIRED], true)) {
                $this->invalidState();
            }
            $from = $intake->status;
            $intake->forceFill([
                'status' => PublicPatientIntake::STATUS_UNDER_REVIEW,
                'review_started_at' => now()->utc(),
                'reviewing_user_id' => $actor->id,
                'lock_version' => $intake->lock_version + 1,
            ])->save();
            $this->record('public_intake.review_started', $intake, $actor, $from);
        });
    }

    /** @param array<string, mixed> $attributes */
    public function correct(User $actor, string $publicId, array $attributes): PublicPatientIntake
    {
        $expectedVersion = (int) ($attributes['lock_version'] ?? 0);
        $current = $this->scoped($actor, $publicId);
        abort_if($current->encrypted_payload === null, 410);
        $currentPayload = $current->encrypted_payload;
        $originalPrivacyNoticeVersion = (string) $currentPayload['consent']['privacy_notice_version'];
        $attributes['submission_type'] = $currentPayload['submission_type'];
        $attributes['guardian_attestation'] = $currentPayload['guardian']['attested'] ?? false;
        $attributes['consent_confirmed'] = true;
        $attributes['privacy_notice_version'] = $originalPrivacyNoticeVersion;
        // A staff correction must never be blocked by, or silently rewritten to, a
        // privacy notice version that changed after this Patient consented; it is
        // validated and re-stamped against the intake's own original version.
        $payload = $this->payloads->validate(
            $attributes,
            $current->organisation_id,
            $originalPrivacyNoticeVersion,
            app(RegistrationSettingsService::class)->sessionPolicy(PublicIntakeSession::query()->findOrFail($current->public_intake_session_id)),
            app(PublicPatientIntakeService::class)->collectsContactDetails(PublicIntakeSession::query()->findOrFail($current->public_intake_session_id)),
        );

        return $this->transition($actor, $publicId, $expectedVersion, function (PublicPatientIntake $intake) use ($actor, $payload): void {
            if (! in_array($intake->status, [
                PublicPatientIntake::STATUS_PENDING,
                PublicPatientIntake::STATUS_UNDER_REVIEW,
                PublicPatientIntake::STATUS_CORRECTION_REQUIRED,
            ], true)) {
                $this->invalidState();
            }
            $from = $intake->status;
            $intake->forceFill([
                'status' => PublicPatientIntake::STATUS_UNDER_REVIEW,
                'encrypted_payload' => $payload,
                'payload_fingerprint' => $this->publicIntakes->fingerprint($payload),
                'review_started_at' => $intake->review_started_at ?? now()->utc(),
                'reviewing_user_id' => $actor->id,
                'lock_version' => $intake->lock_version + 1,
            ])->save();
            $this->record('public_intake.corrected', $intake, $actor, $from, ['changed_groups' => ['patient', 'guardian', 'visit']]);
        });
    }

    public function requireCorrection(User $actor, string $publicId, int $expectedVersion, ?string $note = null): PublicPatientIntake
    {
        $note = $this->note($note);

        return $this->transition($actor, $publicId, $expectedVersion, function (PublicPatientIntake $intake) use ($actor, $note): void {
            if (! in_array($intake->status, [PublicPatientIntake::STATUS_PENDING, PublicPatientIntake::STATUS_UNDER_REVIEW], true)) {
                $this->invalidState();
            }
            $from = $intake->status;
            $intake->forceFill([
                'status' => PublicPatientIntake::STATUS_CORRECTION_REQUIRED,
                'correction_required_at' => now()->utc(),
                'reviewing_user_id' => $actor->id,
                'review_note' => $note,
                'lock_version' => $intake->lock_version + 1,
            ])->save();
            $this->record('public_intake.correction_required', $intake, $actor, $from, ['note_given' => $note !== null]);
        });
    }

    public function reject(User $actor, string $publicId, int $expectedVersion, string $category, ?string $note = null): PublicPatientIntake
    {
        $note = $this->note($note);
        Validator::make(['category' => $category], [
            'category' => ['required', Rule::in(PublicPatientIntake::REJECTION_CATEGORIES)],
        ])->validate();

        return $this->transition($actor, $publicId, $expectedVersion, function (PublicPatientIntake $intake) use ($actor, $category, $note): void {
            if (! in_array($intake->status, [
                PublicPatientIntake::STATUS_PENDING,
                PublicPatientIntake::STATUS_UNDER_REVIEW,
                PublicPatientIntake::STATUS_CORRECTION_REQUIRED,
            ], true)) {
                $this->invalidState();
            }
            $from = $intake->status;
            $intake->forceFill([
                'status' => PublicPatientIntake::STATUS_REJECTED,
                'rejected_at' => now()->utc(),
                'rejected_by_user_id' => $actor->id,
                'rejection_category' => $category,
                'review_note' => $note,
                'payload_purge_at' => $intake->submitted_at->addDays((int) config('public-intake.retention_days', 30)),
                'lock_version' => $intake->lock_version + 1,
            ])->save();
            $this->record('public_intake.rejected', $intake, $actor, $from, ['reason_category' => $category, 'note_given' => $note !== null]);
        });
    }

    /** @param array<string, mixed> $attributes
     * @return array{intake: PublicPatientIntake, patient: Patient|null, visit: Visit|null, queue: QueueEntry|OtcQueueEntry|null}
     */
    public function accept(User $actor, string $publicId, array $attributes): array
    {
        $validated = Validator::make($attributes, [
            'lock_version' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'],
            'resolution' => ['required', Rule::in(['match', 'create'])],
            'guardian_choice' => ['nullable', Rule::in(['keep', 'use_incoming'])],
            'guardian_relationship' => ['nullable', Rule::in(PatientGuardianService::RELATIONSHIPS)],
            'guardian_lock_version' => ['nullable', 'integer', 'min:0'],
            'patient_number' => ['nullable', 'required_if:resolution,match', 'string', 'max:20'],
            'duplicate_override' => ['nullable', 'boolean'],
            'assigned_doctor_user_id' => ['nullable', 'integer'],
            'visit_reason_public_ids' => ['nullable', 'array', 'max:5'],
            'visit_reason_public_ids.*' => ['required', 'uuid', 'distinct'],
            'priority' => ['required', Rule::in(['normal', 'urgent'])],
            'coverage_type' => ['required', Rule::in(['self_pay', 'panel'])],
            'panel_id' => ['nullable', 'required_if:coverage_type,panel', 'integer'],
            'coverage_member_reference' => ['nullable', 'string', 'max:100'],
            'coverage_verified' => ['accepted'],
            'confirm_repeat' => ['nullable', 'boolean'],
        ])->validate();
        $branch = $this->authorizedBranch($actor);
        $fingerprint = $this->publicIntakes->fingerprint(Arr::except($validated, ['lock_version']));

        return DB::transaction(function () use ($actor, $publicId, $validated, $branch, $fingerprint): array {
            $intake = PublicPatientIntake::query()
                ->where('public_id', $publicId)
                ->where('organisation_id', $actor->organisation_id)
                ->where('branch_id', $branch->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($intake->status === PublicPatientIntake::STATUS_ACCEPTED) {
                if (! hash_equals((string) $intake->acceptance_idempotency_key, $validated['idempotency_key'])
                    || ! hash_equals((string) $intake->acceptance_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This intake was already accepted with different details. Reload the record.',
                    ]);
                }

                return $this->acceptedResult($intake);
            }
            if (! in_array($intake->status, [PublicPatientIntake::STATUS_PENDING, PublicPatientIntake::STATUS_UNDER_REVIEW], true)) {
                $this->invalidState();
            }
            if ($intake->lock_version !== (int) $validated['lock_version']) {
                $this->stale();
            }
            if ($intake->encrypted_payload === null || ! $intake->expires_at->isFuture()) {
                throw ValidationException::withMessages(['intake' => 'This intake has expired and can no longer be accepted.']);
            }

            if ($intake->status === PublicPatientIntake::STATUS_PENDING) {
                $from = $intake->status;
                $intake->forceFill([
                    'status' => PublicPatientIntake::STATUS_UNDER_REVIEW,
                    'review_started_at' => now()->utc(),
                    'reviewing_user_id' => $actor->id,
                    'lock_version' => $intake->lock_version + 1,
                ])->save();
                $this->record('public_intake.review_started', $intake, $actor, $from);
            }

            $collidingVisit = Visit::query()
                ->where('organisation_id', $actor->organisation_id)
                ->where('idempotency_key', $validated['idempotency_key'])
                ->lockForUpdate()
                ->first();
            if ($collidingVisit !== null) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'This acceptance key has already been used for another registration. Reload and try again.',
                ]);
            }

            $payload = Arr::wrap($intake->encrypted_payload);
            $isOtc = data_get($payload, 'visit.kind') === 'otc';
            if (! empty($payload['guardian'])) {
                $actor = app(PatientGuardianService::class)->authority($actor, ['expected_branch_id' => $branch->id], 'public_intakes.review.branch');
            }
            if ($validated['resolution'] === 'match') {
                $patient = Patient::query()
                    ->where('organisation_id', $actor->organisation_id)
                    ->where('patient_number', $validated['patient_number'])
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($patient->isMergedAway()) {
                    throw ValidationException::withMessages(['patient_number' => 'This record was merged into another patient. Choose the kept record instead.']);
                }
                $this->record('public_intake.matched', $intake, $actor, $intake->status, ['patient_id' => $patient->id]);
            } else {
                $patient = $this->patients->createForIntake($actor, $intake, (bool) ($validated['duplicate_override'] ?? false), $validated['guardian_relationship'] ?? null);
                $this->record('public_intake.patient_created', $intake, $actor, $intake->status, ['patient_id' => $patient->id]);
            }

            if ($validated['resolution'] === 'match' && ($incoming = $payload['guardian'] ?? null)) {
                $guardians = app(PatientGuardianService::class);
                $current = $guardians->contact($patient);
                if ($current && empty($validated['guardian_choice'])) {
                    throw ValidationException::withMessages(['guardian_choice' => 'Compare both guardian contacts and explicitly choose which one to keep.']);
                }
                if (($validated['guardian_choice'] ?? 'use_incoming') === 'use_incoming' && ($current || $guardians->minor($patient->date_of_birth?->format('Y-m-d'), $actor))) {
                    $contactInput = ['date_of_birth' => $patient->date_of_birth?->format('Y-m-d'), 'guardian' => ['relationship' => $validated['guardian_relationship'] ?? $incoming['relationship'], 'full_name' => $incoming['name'], 'phone' => $incoming['contact_number'], 'phone_country' => $payload['patient']['phone_country'] ?? 'MY', 'email' => $incoming['email'] ?? null, 'lock_version' => $validated['guardian_lock_version'] ?? 0, 'retry_key' => $validated['idempotency_key']]];
                    $contact = $guardians->validate($actor, $contactInput, $patient);
                    if ($contact) {
                        $actor = $guardians->authority($actor, ['expected_branch_id' => $branch->id], 'patients.update.organisation');
                        $guardians->save($actor, $patient, $contact, $contactInput, 'use_incoming');
                    }
                } elseif ($current) {
                    Gate::forUser($actor)->authorize('view', $patient);
                    if ((int) ($validated['guardian_lock_version'] ?? -1) !== $current['lock_version']) {
                        throw ValidationException::withMessages(['guardian_lock_version' => 'The guardian contact changed. Reload before accepting.']);
                    }
                    if (! $this->audit->record('public_intake.guardian_kept', $intake, ['patient_id' => $patient->id, 'public_intake_public_id' => $intake->public_id], $actor, $intake->branch, $intake->organisation_id)) {
                        abort(503, 'The guardian decision could not be audited. Try again.');
                    }
                }
            }

            // Rebuild page 5 (owner, 22 Dec 2026, prototype): the doctor may be left on "Auto (recommended)" and the
            // visit reason comes from the purpose the patient chose on the form.
            $doctorId = $validated['assigned_doctor_user_id'] ?? null;
            $reasonIds = $validated['visit_reason_public_ids'] ?? [];
            if (! $isOtc) {
                $doctorId = filled($doctorId) ? (int) $doctorId : $this->autoDoctor($actor, $branch, $patient->id);
                if ($doctorId === null) {
                    throw ValidationException::withMessages([
                        'assigned_doctor_user_id' => 'No doctor can take this patient today. Choose a doctor.',
                    ]);
                }
                if ($reasonIds === []) {
                    $reasonIds = [app(VisitReasonService::class)->create($actor, self::PURPOSE_REASONS[data_get($payload, 'visit.purpose')] ?? self::PURPOSE_REASONS['doctor_illness'])->public_id];
                }
            }
            $visit = $this->visits->register($actor, [
                'idempotency_key' => $validated['idempotency_key'],
                'expected_branch_id' => $branch->id,
                'patient_number' => $patient->patient_number,
                'visit_type' => $isOtc ? 'otc' : 'consultation',
                'assigned_doctor_user_id' => $isOtc ? null : $doctorId,
                'visit_reason_public_ids' => $isOtc ? [] : $reasonIds,
                'priority' => $validated['priority'],
                'coverage_type' => $validated['coverage_type'],
                'panel_id' => $validated['panel_id'] ?? null,
                'coverage_member_reference' => $validated['coverage_member_reference'] ?? null,
                'confirm_repeat' => (bool) ($validated['confirm_repeat'] ?? false),
                'intake_purpose' => data_get($payload, 'visit.purpose'),
                'chief_complaint' => data_get($payload, 'visit.chief_complaint'),
                'complaint_duration' => data_get($payload, 'visit.duration'),
            ]);
            $this->record('public_intake.visit_created', $intake, $actor, $intake->status, ['visit_id' => $visit->id]);

            $queue = $isOtc
                ? $this->otcQueue->enter($actor, $visit, ['expected_branch_id' => $branch->id])
                : $this->queue->enter($actor, $visit, [
                    'expected_branch_id' => $branch->id,
                    'visit_lock_version' => $visit->lock_version,
                ]);
            $this->record('public_intake.queue_created', $intake, $actor, $intake->status, [
                $isOtc ? 'otc_queue_entry_id' : 'queue_entry_id' => $queue->id,
            ]);

            $from = $intake->status;
            $now = now()->utc();
            $intake->forceFill([
                'status' => PublicPatientIntake::STATUS_ACCEPTED,
                'accepted_at' => $now,
                'accepted_by_user_id' => $actor->id,
                'acceptance_idempotency_key' => $validated['idempotency_key'],
                'acceptance_fingerprint' => $fingerprint,
                'patient_id' => $patient->id,
                'visit_id' => $visit->id,
                'queue_entry_id' => $queue instanceof QueueEntry ? $queue->id : null,
                'otc_queue_entry_id' => $queue instanceof OtcQueueEntry ? $queue->id : null,
                'payload_purge_at' => $now->copy()->addDays((int) config('public-intake.retention_days', 30)),
                'lock_version' => $intake->lock_version + 1,
            ])->save();
            $this->record('public_intake.accepted', $intake, $actor, $from, [
                'patient_id' => $patient->id,
                'visit_id' => $visit->id,
                ($isOtc ? 'otc_queue_entry_id' : 'queue_entry_id') => $queue->id,
                'coverage_type' => $validated['coverage_type'],
                'panel_id' => $validated['panel_id'] ?? null,
            ]);

            return compact('intake', 'patient', 'visit', 'queue');
        }, 3);
    }

    private function authorizedBranch(User $actor): Branch
    {
        if (! $actor->is_active || ! $actor->can('visits.create.branch')
            || ! $actor->can('queue.enter.branch') || ! $actor->can('patients.search.organisation')
            || ! $actor->can('public_intakes.review.branch')) {
            throw new AuthorizationException;
        }
        $branch = $this->branches->activeBranch($actor);
        if (! $branch || ! $this->branches->canSelect($actor, $branch)) {
            throw new AuthorizationException;
        }

        return $branch;
    }

    private function scoped(User $actor, string $publicId): PublicPatientIntake
    {
        $branch = $this->authorizedBranch($actor);

        return PublicPatientIntake::query()
            ->where('public_id', $publicId)
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->firstOrFail();
    }

    /** @param callable(PublicPatientIntake): void $callback */
    private function transition(User $actor, string $publicId, int $expectedVersion, callable $callback): PublicPatientIntake
    {
        $branch = $this->authorizedBranch($actor);

        return DB::transaction(function () use ($actor, $publicId, $expectedVersion, $branch, $callback): PublicPatientIntake {
            $intake = PublicPatientIntake::query()
                ->where('public_id', $publicId)
                ->where('organisation_id', $actor->organisation_id)
                ->where('branch_id', $branch->id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($intake->lock_version !== $expectedVersion) {
                $this->stale();
            }
            $callback($intake);

            return $intake->refresh();
        }, 3);
    }

    /** @param array<string, mixed> $payload
     * @return list<array<string, mixed>>
     */
    private function duplicateCandidates(User $actor, array $payload): array
    {
        Gate::forUser($actor)->authorize('viewAny', Patient::class);
        $patientData = Arr::wrap($payload['patient'] ?? []);
        // Accept checks the normalised patient (search name, normalised phone), so the list must too: the stored payload
        // has neither, and without them a soft match (name, date of birth, phone) that Accept refuses on was never listed.
        try {
            $normalised = $this->identity->normalizePatient($patientData);
        } catch (ValidationException) {
            $normalised = $patientData;
        }
        $candidates = $this->identity->possibleDuplicates($actor->organisation_id, $normalised);
        $identifier = Arr::wrap($patientData['identifiers'][0] ?? []);
        $exactKeptId = null;
        if ($identifier !== []) {
            $exactId = PatientIdentifier::query()
                ->where('organisation_id', $actor->organisation_id)
                ->where('identifier_type', $identifier['identifier_type'] ?? null)
                ->where('issuing_country_code', $identifier['issuing_country_code'] ?? null)
                ->where('normalized_value', $identifier['value'] ?? null)
                ->whereNull('retired_at')
                ->value('patient_id');
            if ($exactId) {
                $exact = Patient::query()->whereKey($exactId)->where('organisation_id', $actor->organisation_id)->first();
                if ($exact) {
                    // REG-3: an IC or passport on a merged-away record offers its kept record.
                    $kept = PatientMergeLinks::kept($exact);
                    $exactKeptId = $kept->id;
                    $candidates->prepend($kept);
                }
            }
        }

        $results = $candidates->unique('id')->take(5)->map(function (Patient $patient) use ($actor, $exactKeptId, $normalised): array {
            $patient->loadMissing('identifiers');
            $identifier = $patient->identifiers->firstWhere('retired_at', null);

            return [
                'patientNumber' => $patient->patient_number,
                'fullName' => $patient->full_name,
                'dateOfBirth' => $patient->date_of_birth?->format('Y-m-d'),
                'maskedPhone' => $this->identity->maskPhone($patient->mobile_phone),
                // Rebuild page 5 (owner, 22 Dec 2026): the prototype compares the phone. The whole number shows only to
                // a viewer who may open the patient; Same/Differs is worked out here, so the screen never needs the raw value.
                'phone' => $actor->can('patients.view.organisation') ? PrintedPhone::format($patient->mobile_phone) : $this->identity->maskPhone($patient->mobile_phone),
                'lastVisit' => ($last = Visit::query()->where('patient_id', $patient->id)->max('registered_at')) === null ? null : Carbon::parse($last)->toIso8601String(),
                'samePhone' => $patient->mobile_phone !== null && $patient->mobile_phone === ($normalised['mobile_phone'] ?? null),
                'canWhatsapp' => $actor->can('patients.view.organisation') && WhatsAppNumber::normalize($patient->mobile_phone) !== null,
                'maskedIdentifier' => $identifier
                    ? $this->identity->maskIdentifier($identifier->identifier_type, $identifier->normalized_value) : null,
                // Page review 13: the same IC or passport as the form, so the review page picks it for the CA to check.
                'exactIdentifier' => $patient->id === $exactKeptId,
            ];
        })->all();

        return array_values($results);
    }

    /** @return array{intake: PublicPatientIntake, patient: Patient|null, visit: Visit|null, queue: QueueEntry|OtcQueueEntry|null} */
    private function acceptedResult(PublicPatientIntake $intake): array
    {
        $intake->loadMissing(['patient', 'visit', 'queueEntry', 'otcQueueEntry']);

        return [
            'intake' => $intake,
            'patient' => $intake->patient,
            'visit' => $intake->visit,
            'queue' => $intake->queueEntry ?? $intake->otcQueueEntry,
        ];
    }

    /** @param array<string, mixed> $extra */
    private function record(string $event, PublicPatientIntake $intake, User $actor, string $from, array $extra = []): void
    {
        $this->audit->record($event, $intake, [
            'public_intake_public_id' => $intake->public_id,
            'from_state' => $from,
            'to_state' => $intake->status,
            ...$extra,
        ], $actor, $intake->branch, $intake->organisation_id);
    }

    /**
     * "Auto (recommended)": AUTO-1's pick when the branch has it on and a published roster; otherwise the eligible
     * doctor who has a room, is free, then has the fewest waiting (lowest id breaks a tie). Null when nobody is eligible.
     */
    private function autoDoctor(User $actor, Branch $branch, ?int $patientId): ?int
    {
        $assignment = app(DoctorAssignmentService::class);
        $now = CarbonImmutable::now();
        if ($assignment->isAvailable($branch, $now)) {
            return $assignment->pick($actor, $branch, $now, $patientId)['doctorId'];
        }
        $ids = app(VisitDoctorEligibilityService::class)->eligibleDoctorIds($branch, $now->setTimezone($branch->timezone)->toDateString());
        $users = User::query()->where('organisation_id', $actor->organisation_id)->whereIn('id', $ids)->get()->keyBy('id');
        $status = $assignment->todayStatus($branch, $users);
        uksort($status, fn (int $a, int $b): int => [! $status[$a]['room'], ! $status[$a]['free'], $status[$a]['waiting'], $a]
            <=> [! $status[$b]['room'], ! $status[$b]['free'], $status[$b]['waiting'], $b]);

        return array_key_first($status);
    }

    /** The typed note is kept encrypted on the intake and never audited (it may name the patient). */
    private function note(?string $note): ?string
    {
        $note = $note === null ? '' : trim($note);

        return $note === '' ? null : mb_substr($note, 0, 500);
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['lock_version' => 'This record has changed. Reload and review it again.']);
    }

    private function invalidState(): never
    {
        throw ValidationException::withMessages(['status' => 'This action is not allowed for the current status.']);
    }

    /**
     * The list never surfaces a duplicate-candidate hint (the frontend never
     * renders one), so this intentionally omits the {@see duplicateCandidates()}
     * query — computing it per row was the listing's N+1 (R1-05). Duplicate
     * candidates remain available, computed once, on the single-intake Verify
     * page via {@see detail()}.
     *
     * @return array{name: string, age: int|null, purpose: string|null, complaint: string|null, duration: string|null}
     */
    /** @param Collection<int, string> $panelNames */
    private function coverageLabel(PublicPatientIntake $intake, $panelNames): string
    {
        $coverage = Arr::wrap(data_get(Arr::wrap($intake->encrypted_payload), 'coverage'));

        return ($coverage['type'] ?? null) === 'panel'
            ? 'Panel · '.($panelNames[$coverage['panel_id'] ?? 0] ?? 'not found')
            : 'Self-pay';
    }

    /** @return array<string, mixed> */
    private function summary(PublicPatientIntake $intake): array
    {
        $payload = Arr::wrap($intake->encrypted_payload);
        $dateOfBirth = data_get($payload, 'patient.date_of_birth');

        return [
            'name' => (string) data_get($payload, 'patient.full_name', ''),
            'age' => $this->ageOrNull($dateOfBirth),
            'purpose' => data_get($payload, 'visit.purpose'),
            'complaint' => data_get($payload, 'visit.chief_complaint'),
            'duration' => data_get($payload, 'visit.duration'),
        ];
    }

    /**
     * Displayed age is derived, never trusted verbatim: a malformed, future or
     * implausible stored date of birth (legacy or synthetic data) must show as
     * unavailable rather than an impossible age such as "2023 years".
     *
     * The date is parsed strictly as Y-m-d. A lenient parser reads text such as
     * '2023' as a clock time, which produces a plausible-looking age that depends
     * on the hour, so anything that is not exactly a real Y-m-d date is unavailable.
     */
    private function ageOrNull(mixed $dateOfBirth): ?int
    {
        if (! is_string($dateOfBirth) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dateOfBirth) !== 1) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $dateOfBirth);
        } catch (\Throwable) {
            return null;
        }

        if (! $parsed instanceof Carbon || $parsed->format('Y-m-d') !== $dateOfBirth) {
            return null;
        }

        if ($parsed->isFuture()) {
            return null;
        }

        $age = $parsed->age;

        return $age >= 0 && $age <= 130 ? $age : null;
    }
}
