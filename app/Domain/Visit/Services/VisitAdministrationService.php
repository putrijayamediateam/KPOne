<?php

namespace App\Domain\Visit\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Clinical\Services\ConsultationLocks;
use App\Domain\Clinical\Triage\TriagePermissions;
use App\Domain\Identity\Models\StaffBranchAssignment;
use App\Domain\Identity\Models\StaffProfile;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Patient\Models\Patient;
use App\Domain\Queue\Models\OtcQueueEntry;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\Services\OtcQueueService;
use App\Domain\Visit\Models\Panel;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VisitAdministrationService
{
    public function __construct(
        private BranchAccessService $branches,
        private VisitDoctorEligibilityService $doctors,
        private VisitReasonService $reasons,
        private AuditRecorder $audit,
        private VisitPanelNoteService $panelNotes = new VisitPanelNoteService,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function update(Visit $visit, array $attributes, User $actor): Visit
    {
        Gate::forUser($actor)->authorize('update', $visit);
        $branch = $this->assertActiveBranch($actor, $visit, $attributes);
        $validated = $this->validateUpdate($attributes);

        return DB::transaction(function () use ($visit, $validated, $actor, $branch): Visit {
            // Lock order (ConsultationLocks, as Call In and Call next): every user involved first, in ascending id: the
            // actor, the doctor now assigned and the doctor it may be changed to; then the Visit rows below. A doctor
            // change then waits for, or is waited for by, a Call In or Call next on the same doctors instead of
            // crossing it. If the assigned doctor changed meanwhile, the Visit version no longer matches and the edit
            // is refused as stale before anything is written.
            ConsultationLocks::users($actor->organisation_id, [
                $actor->id,
                $visit->assigned_doctor_user_id,
                $validated['assigned_doctor_user_id'] ?? null,
            ]);
            $this->lockActor($actor, $branch, 'visits.update.branch');
            if (array_key_exists('coverage_panel_note', $validated) || filled($validated['panel_note_idempotency_key'] ?? null)) {
                $this->panelNotes->lockCommands($actor);
            }
            Patient::query()->whereKey($visit->patient_id)->lockForUpdate()->firstOrFail();
            $locked = Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $noteValue = $this->panelNotes->value($validated, $locked);
            $noteCommand = array_key_exists('coverage_panel_note', $validated) || filled($validated['panel_note_idempotency_key'] ?? null) || $noteValue !== $locked->coverage_panel_note;
            if ($noteCommand) {
                Validator::make($validated, ['panel_note_idempotency_key' => ['required', 'uuid']])->validate();
            }
            $noteHash = $this->panelNotes->hash($actor, 'update', $validated, $locked);
            if ($noteCommand && $this->panelNotes->replay($actor, $locked, $validated['panel_note_idempotency_key'], $noteHash)) {
                return $locked;
            }
            $this->assertMutable($locked, (int) $validated['lock_version']);
            $queueEntry = QueueEntry::query()
                ->where('visit_id', $locked->id)
                ->lockForUpdate()
                ->first();
            $this->assertQueueAllowsUpdate($queueEntry, $validated['queue_lock_version'] ?? null, $validated['visit_type']);
            $this->assertOtcListAllowsUpdate($locked, $validated['visit_type']);

            [, , $effectiveDate] = $this->branchDay($branch);
            $doctor = null;
            if ($validated['assigned_doctor_user_id'] !== null) {
                $doctor = $this->doctors->lockAndValidate($validated['assigned_doctor_user_id'], $branch, $effectiveDate);
            }
            $panel = $this->lockPanel($actor, $validated);
            $before = $locked->only([
                'visit_type', 'priority', 'visit_reason', 'assigned_doctor_user_id', 'coverage_type',
                'panel_id', 'coverage_panel_name_snapshot', 'coverage_member_reference', 'coverage_panel_note', 'visit_note',
            ]);
            $reasonSelectionProvided = array_key_exists('visit_reason_public_ids', $validated);
            $currentStructured = $locked->reasonAssignments()->exists();
            $beforeReasonIds = $locked->reasonAssignments()
                ->orderBy('position')
                ->pluck('visit_reason_catalogue_item_id')
                ->map(fn ($id): int => (int) $id)
                ->all();
            $reasons = $reasonSelectionProvided
                ? $this->reasons->resolve($actor, $validated['visit_reason_public_ids'], $validated['visit_type'] === 'consultation', $locked)
                : collect();
            if ($currentStructured && ! $reasonSelectionProvided && $validated['visit_type'] === 'consultation') {
                throw ValidationException::withMessages(['visit_reason_public_ids' => 'Select at least one Visit Reason.']);
            }
            $primaryReasonSnapshot = $reasonSelectionProvided
                ? $this->reasons->replace($locked, $reasons)
                : $locked->visit_reason;
            $locked->forceFill([
                'visit_type' => $validated['visit_type'],
                'priority' => $validated['priority'],
                'visit_reason' => $primaryReasonSnapshot,
                'assigned_doctor_user_id' => $doctor?->id,
                'coverage_type' => $validated['coverage_type'],
                'panel_id' => $panel?->id,
                'coverage_panel_name_snapshot' => $panel?->name,
                'coverage_member_reference' => $validated['coverage_type'] === 'panel'
                    ? $validated['coverage_member_reference'] : null,
                'coverage_panel_note' => $noteValue,
                'visit_note' => array_key_exists('visit_note', $validated) ? $validated['visit_note'] : $locked->visit_note,
                'updated_by_user_id' => $actor->id,
                'lock_version' => $locked->lock_version + 1,
            ])->save();
            if ($reasonSelectionProvided) {
                if ($beforeReasonIds !== $reasons->pluck('id')->map(fn ($id): int => (int) $id)->all()) {
                    $this->audit->record('visit.reasons.updated', $locked, [
                        'selected_reason_count' => $reasons->count(),
                        'record_version' => $locked->lock_version,
                    ], $actor, $locked->branch);
                }
            }

            if ($noteCommand) {
                $this->panelNotes->record($actor, $locked, $validated['panel_note_idempotency_key'], $noteHash);
            }
            $this->recordChanges($locked, $before, $actor);

            return $locked->refresh();
        }, 3);
    }

    /**
     * TRI-1a: a yellow or red triage zone puts a Waiting consultation into the existing Urgent order. Called only by
     * TriageService inside its transaction, after it took the users, actor, visit and queue locks in the
     * ConsultationLocks order and checked the triage permission under lock. Writes the same audit rows a
     * priority-only visit edit writes. Never lowers priority.
     */
    public function raiseToUrgentForTriage(Visit $lockedVisit, QueueEntry $lockedQueue, User $lockedActor, Branch $branch, int $triageAssessmentId): void
    {
        abort_unless(DB::transactionLevel() > 0, 409);
        if (! $lockedActor->is_active || ! $lockedActor->can(TriagePermissions::RECORD_BRANCH)
            || $lockedVisit->organisation_id !== $lockedActor->organisation_id || $lockedVisit->branch_id !== $branch->id
            || $lockedQueue->visit_id !== $lockedVisit->id) {
            throw new AuthorizationException('You may not change this Visit.');
        }
        if ($lockedVisit->status !== Visit::STATUS_REGISTERED || $lockedVisit->visit_type !== 'consultation'
            || $lockedQueue->status !== QueueEntry::STATUS_WAITING || $lockedVisit->priority === 'urgent') {
            return;
        }
        $lockedVisit->forceFill([
            'priority' => 'urgent',
            'updated_by_user_id' => $lockedActor->id,
            'lock_version' => $lockedVisit->lock_version + 1,
        ])->save();
        $details = $this->audit->record('visit.details.updated', $lockedVisit, [
            'changed_fields' => ['priority'],
            'sensitive_fields_changed' => [],
            'record_version' => $lockedVisit->lock_version,
        ], $lockedActor, $branch);
        $marked = $this->audit->record('visit.priority.marked_urgent', $lockedVisit, [
            'record_version' => $lockedVisit->lock_version,
            'source' => 'triage',
            'triage_assessment_id' => $triageAssessmentId,
        ], $lockedActor, $branch);
        abort_if($details === null || $marked === null, 503, 'Unable to record the audit. Try again.');
    }

    /** @param array<string, mixed> $attributes */
    public function cancel(Visit $visit, array $attributes, User $actor): Visit
    {
        Gate::forUser($actor)->authorize('cancel', $visit);
        $branch = $this->assertActiveBranch($actor, $visit, $attributes);
        $validated = Validator::make($attributes, [
            'expected_branch_id' => ['required', 'integer'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'queue_lock_version' => ['nullable', 'integer', 'min:1'],
            'cancellation_reason' => ['required', 'string', 'max:500'],
        ])->validate();
        $reason = trim($validated['cancellation_reason']);
        if ($reason === '') {
            throw ValidationException::withMessages(['cancellation_reason' => 'A cancellation reason is required.']);
        }

        return DB::transaction(function () use ($visit, $validated, $reason, $actor, $branch): Visit {
            $this->lockActor($actor, $branch, 'visits.cancel.branch');
            Patient::query()->whereKey($visit->patient_id)->lockForUpdate()->firstOrFail();
            $locked = Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $this->assertMutable($locked, (int) $validated['lock_version']);
            $queueEntry = QueueEntry::query()
                ->where('visit_id', $locked->id)
                ->lockForUpdate()
                ->first();
            $this->assertQueueAllowsCancellation($queueEntry, $validated['queue_lock_version'] ?? null);
            $locked->forceFill([
                'status' => Visit::STATUS_CANCELLED,
                'cancelled_at' => now()->utc(),
                'cancelled_by_user_id' => $actor->id,
                'cancellation_reason' => $reason,
                'updated_by_user_id' => $actor->id,
                'lock_version' => $locked->lock_version + 1,
            ])->save();
            if ($queueEntry) {
                $queueEntry->forceFill([
                    'status' => QueueEntry::STATUS_REMOVED,
                    'removed_at' => $locked->cancelled_at,
                    'updated_by_user_id' => $actor->id,
                    'lock_version' => $queueEntry->lock_version + 1,
                ])->save();
                $this->audit->record('queue.removed', $queueEntry, [
                    'from_state' => QueueEntry::STATUS_WAITING,
                    'to_state' => QueueEntry::STATUS_REMOVED,
                    'record_version' => $queueEntry->lock_version,
                ], $actor, $branch);
            }
            if ($locked->visit_type === 'otc') {
                app(OtcQueueService::class)->leaveForCancellation($locked, $actor, $branch);
            }
            $this->audit->record('visit.cancelled', $locked, [
                'record_version' => $locked->lock_version,
            ], $actor, $branch);

            return $locked->refresh();
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function validateUpdate(array $attributes): array
    {
        $validated = Validator::make($attributes, [
            'expected_branch_id' => ['required', 'integer'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'queue_lock_version' => ['nullable', 'integer', 'min:1'],
            'visit_type' => ['required', Rule::in(['consultation', 'otc'])],
            'assigned_doctor_user_id' => ['nullable', 'integer', 'required_if:visit_type,consultation'],
            'visit_reason' => ['prohibited'],
            'visit_reason_public_ids' => ['sometimes', 'array', 'max:5'],
            'visit_reason_public_ids.*' => ['required', 'uuid', 'distinct'],
            'priority' => ['required', Rule::in(['normal', 'urgent'])],
            'coverage_type' => ['required', Rule::in(['self_pay', 'panel'])],
            'panel_id' => ['nullable', 'integer', 'required_if:coverage_type,panel'],
            'coverage_member_reference' => ['nullable', 'string', 'max:100'],
            'coverage_panel_note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'panel_note_panel_id' => ['nullable', 'integer'],
            'panel_note_idempotency_key' => [Rule::requiredIf(fn (): bool => array_key_exists('coverage_panel_note', $attributes)), 'nullable', 'uuid'],
            // Rebuild page 3: the front desk's short visit note; left out = unchanged.
            'visit_note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ])->validate();
        if (array_key_exists('visit_note', $validated)) {
            $validated['visit_note'] = $this->nullableTrim($validated['visit_note']);
        }
        $validated['coverage_member_reference'] = $this->nullableTrim($validated['coverage_member_reference'] ?? null);
        $validated['assigned_doctor_user_id'] = isset($validated['assigned_doctor_user_id'])
            ? (int) $validated['assigned_doctor_user_id'] : null;
        $validated['panel_id'] = isset($validated['panel_id']) ? (int) $validated['panel_id'] : null;
        if ($validated['coverage_type'] === 'self_pay') {
            $validated['panel_id'] = null;
            $validated['coverage_member_reference'] = null;
        }

        return $validated;
    }

    /** @param array<string, mixed> $attributes */
    private function assertActiveBranch(User $actor, Visit $visit, array $attributes): Branch
    {
        $active = $this->branches->activeBranch($actor);
        if (! $active || $active->id !== $visit->branch_id || (int) ($attributes['expected_branch_id'] ?? 0) !== $active->id) {
            throw ValidationException::withMessages([
                'expected_branch_id' => 'The active branch changed or does not own this Visit. Review and retry.',
            ]);
        }

        return $active;
    }

    private function lockActor(User $actor, Branch $branch, string $permission): User
    {
        $locked = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
        $profile = StaffProfile::query()->where('user_id', $locked->id)->lockForUpdate()->first();
        if ($profile) {
            StaffBranchAssignment::query()
                ->where('staff_profile_id', $profile->id)
                ->lockForUpdate()
                ->get();
            $locked->unsetRelation('staffProfile');
        }
        if (! $locked->is_active || ! $locked->can($permission) || ! $this->branches->canSelect($locked, $branch)) {
            throw new AuthorizationException('You may not change this Visit.');
        }

        return $locked;
    }

    private function assertMutable(Visit $visit, int $expectedVersion): void
    {
        if ($visit->status !== Visit::STATUS_REGISTERED) {
            throw ValidationException::withMessages(['visit' => 'A cancelled Visit is immutable.']);
        }
        if ($visit->lock_version !== $expectedVersion) {
            throw ValidationException::withMessages([
                'lock_version' => 'This Visit changed after it was opened. Reload and review the latest details.',
            ]);
        }
    }

    private function assertQueueAllowsUpdate(
        ?QueueEntry $entry,
        mixed $expectedVersion,
        string $visitType,
    ): void {
        $this->assertQueueVersion($entry, $expectedVersion);
        if (! $entry) {
            return;
        }
        if ($entry->status !== QueueEntry::STATUS_WAITING) {
            throw ValidationException::withMessages([
                'queue' => 'A Visit cannot be edited after the Patient has been Called In.',
            ]);
        }
        if ($visitType !== 'consultation') {
            throw ValidationException::withMessages([
                'visit_type' => 'A Visit already in the Consultation Queue cannot be changed to OTC.',
            ]);
        }
    }

    /**
     * A Visit that is on, or has left, the OTC waiting list cannot become a consultation: its B number is never reused and
     * the other list would not know it. Staff cancel it and register it again. This deliberately covers a removed OTC
     * entry too: once it has left for dispensing an OTC Dispensary case exists and the Visit has no consultation entry, so
     * the Visit policy would otherwise still allow the edit. (A cancelled Visit is not editable at all.) (A consultation cannot become OTC while
     * it is in the Consultation Queue either: assertQueueAllowsUpdate.)
     */
    private function assertOtcListAllowsUpdate(Visit $visit, string $visitType): void
    {
        if ($visitType === 'otc') {
            return;
        }
        if (OtcQueueEntry::query()->where('visit_id', $visit->id)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages([
                'visit_type' => 'This visit is already in the OTC waiting list, so it cannot be changed to a consultation. Cancel it and register it again.',
            ]);
        }
    }

    private function assertQueueAllowsCancellation(?QueueEntry $entry, mixed $expectedVersion): void
    {
        $this->assertQueueVersion($entry, $expectedVersion);
        if ($entry && $entry->status !== QueueEntry::STATUS_WAITING) {
            throw ValidationException::withMessages([
                'queue' => 'A Visit cannot be cancelled after the Patient has been Called In.',
            ]);
        }
    }

    private function assertQueueVersion(?QueueEntry $entry, mixed $expectedVersion): void
    {
        if (($entry === null && $expectedVersion !== null)
            || ($entry !== null && (int) $expectedVersion !== $entry->lock_version)) {
            throw ValidationException::withMessages([
                'queue_lock_version' => 'This Queue entry changed after the Visit was opened. Reload and review the latest state.',
            ]);
        }
    }

    /** @param array<string, mixed> $validated */
    private function lockPanel(User $actor, array $validated): ?Panel
    {
        if ($validated['coverage_type'] !== 'panel') {
            return null;
        }

        $panel = Panel::query()->whereKey($validated['panel_id'])
            ->where('organisation_id', $actor->organisation_id)
            ->where('is_active', true)->lockForUpdate()->first();
        if (! $panel) {
            throw ValidationException::withMessages(['panel_id' => 'Select an active Panel for this organisation.']);
        }

        return $panel;
    }

    /** @param array<string, mixed> $before */
    private function recordChanges(Visit $visit, array $before, User $actor): void
    {
        $changed = array_keys(array_filter($visit->only(array_keys($before)), fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));
        if ($changed !== []) {
            $this->audit->record('visit.details.updated', $visit, [
                'changed_fields' => array_values(array_diff($changed, ['visit_reason', 'coverage_member_reference', 'coverage_panel_note', 'visit_note'])),
                'sensitive_fields_changed' => array_values(array_intersect($changed, ['visit_reason', 'coverage_member_reference', 'coverage_panel_note', 'visit_note'])),
                'record_version' => $visit->lock_version,
            ], $actor, $visit->branch);
        }
        if ($before['assigned_doctor_user_id'] !== $visit->assigned_doctor_user_id) {
            $this->audit->record('visit.doctor.changed', $visit, ['record_version' => $visit->lock_version], $actor, $visit->branch);
        }
        if ($before['priority'] !== $visit->priority) {
            $event = $visit->priority === 'urgent' ? 'visit.priority.marked_urgent' : 'visit.priority.returned_normal';
            $this->audit->record($event, $visit, ['record_version' => $visit->lock_version], $actor, $visit->branch);
        }
        if ($before['coverage_type'] !== $visit->coverage_type || $before['panel_id'] !== $visit->panel_id) {
            $this->audit->record('visit.coverage.changed', $visit, [
                'coverage_type' => $visit->coverage_type,
                'record_version' => $visit->lock_version,
            ], $actor, $visit->branch);
        }
    }

    /** @return array{0: mixed, 1: mixed, 2: string} */
    private function branchDay(Branch $branch): array
    {
        $local = now()->setTimezone($branch->timezone);

        return [$local->startOfDay()->utc(), $local->endOfDay()->utc(), $local->toDateString()];
    }

    private function nullableTrim(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
