<?php

namespace App\Domain\Visit\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Services\ConsultationLocks;
use App\Domain\Patient\Models\Patient;
use App\Domain\Queue\Models\OtcQueueEntry;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\QueueNumberFormat;
use App\Domain\Queue\Readiness\CallHoldPermissions;
use App\Domain\Queue\Readiness\CallHoldService;
use App\Domain\Queue\Services\OtcQueueService;
use App\Domain\Queue\Services\QueueEntryService;
use App\Domain\Visit\Assignment\DoctorAssignmentService;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * Register a Visit and put it on the waiting list in ONE transaction (owner decision, 2026-11-18: "always send, later
 * can edit or cancel visit"). A consultation joins the A list (Consultation Queue), an OTC visit the B list.
 *
 * Nothing new is decided here: registration is VisitRegistrationService::register and waiting is
 * QueueEntryService::enter or OtcQueueService::enter, each with its own permission, branch, row locks, idempotency and
 * audit (visit.created, then queue.entered or otc_queue.entered). They run inside one outer transaction, so if
 * queuing is refused (for example the doctor is not eligible today) the registration is rolled back too and the person
 * sees the reason; there is never a silent registered-only visit created by this path. The registration's own
 * idempotency key covers the whole step: a retry returns the same Visit and the entry it already has.
 *
 * An account that may register but not queue (no `queue.enter.branch`) registers only, as before; nothing is widened.
 * QR acceptance does the same pair of steps in its own transaction and is unchanged.
 */
class RegisterAndQueueService
{
    public function __construct(
        private VisitRegistrationService $registration,
        private QueueEntryService $queue,
        private OtcQueueService $otcQueue,
        private BranchAccessService $branches,
        private DoctorAssignmentService $assignment,
        private CallHoldService $callHolds,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  validated registration attributes
     * @return array{visit: Visit, queueLabel: string|null}
     */
    public function register(User $actor, array $attributes): array
    {
        // An unauthorised request is refused before any row is locked (the registration step checks again under lock).
        Gate::forUser($actor)->authorize('create', Visit::class);

        // Laravel retries a deadlock only for the OUTERMOST transaction, so the attempts (3, as in the registration and
        // queue steps) are declared here, not on the nested ones. Lock order is the same as Call In, Call next and a
        // Visit edit (ConsultationLocks): the actor and the chosen doctor first, in ascending id, then the patient,
        // the Visit and the queue entry inside the steps below.
        $notReady = (bool) ($attributes['not_ready'] ?? false);
        unset($attributes['not_ready']);
        if ($notReady && (($attributes['visit_type'] ?? null) !== 'consultation' || ! $actor->can(CallHoldPermissions::SET) || ! $actor->can('queue.enter.branch'))) {
            throw ValidationException::withMessages(['not_ready' => 'Only a consultation you send to waiting can be marked not ready to call.']);
        }

        return DB::transaction(function () use ($actor, $attributes, $notReady): array {
            // A replay of an earlier registration returns what it already has; the flag is never set twice.
            $replay = isset($attributes['idempotency_key']) && Visit::query()->where('organisation_id', $actor->organisation_id)
                ->where('idempotency_key', $attributes['idempotency_key'])->exists();
            $doctorId = isset($attributes['assigned_doctor_user_id']) ? (int) $attributes['assigned_doctor_user_id'] : null;
            $attributes = $this->assignDoctor($actor, $attributes, $doctorId);
            $doctorId = isset($attributes['assigned_doctor_user_id']) ? (int) $attributes['assigned_doctor_user_id'] : null;
            ConsultationLocks::users($actor->organisation_id, [$actor->id, $doctorId]);
            $visit = $this->registration->register($actor, $attributes);
            $queueLabel = $this->send($actor, $visit);
            if ($notReady && ! $replay) {
                $this->markNotReady($actor, $visit, (string) $attributes['idempotency_key']);
            }

            return ['visit' => $visit, 'queueLabel' => $queueLabel];
        }, 3);
    }

    /**
     * AUTO-1: with automatic assignment available at the branch (switch on and today's roster published), a blank doctor
     * is filled by the recommendation, and a doctor chosen by hand who is not the recommended one needs a fixed reason.
     * Runs before the registration step and takes the candidate doctors' locks first (ascending id), so the picture it
     * reads cannot change under it. A replay of an earlier registration is left alone. Nothing about sales leaves here.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function assignDoctor(User $actor, array $attributes, ?int $chosen): array
    {
        if (($attributes['visit_type'] ?? null) !== 'consultation') {
            return $attributes;
        }
        // A replay keeps the doctor the first attempt chose, whether or not auto is still on: nothing is picked or audited again.
        $earlier = isset($attributes['idempotency_key']) ? Visit::query()->where('organisation_id', $actor->organisation_id)
            ->where('idempotency_key', $attributes['idempotency_key'])->first() : null;
        if ($earlier !== null) {
            $attributes['assigned_doctor_user_id'] ??= $earlier->assigned_doctor_user_id;

            return $attributes;
        }
        $branch = $this->branches->activeBranch($actor);
        $now = CarbonImmutable::now();
        if (! $branch || (int) ($attributes['expected_branch_id'] ?? 0) !== $branch->id || ! $this->assignment->isAvailable($branch, $now)) {
            return $attributes;
        }
        $patientId = filled($attributes['patient_number'] ?? null)
            ? Patient::query()->where('organisation_id', $actor->organisation_id)->where('patient_number', $attributes['patient_number'])->value('id') : null;
        $pick = $this->assignment->pick($actor, $branch, $now, $patientId === null ? null : (int) $patientId);

        if ($chosen === null) {
            if ($pick['doctorId'] === null) {
                // Auto has nobody to choose: say why, and let the CA pick a doctor by hand.
                throw ValidationException::withMessages(['assigned_doctor_user_id' => $pick['list'] === []
                    ? "No doctor is on today's roster at this branch, so Auto cannot choose one."
                    : 'No doctor on today\'s roster has a room, so Auto cannot choose one. Choose a doctor yourself.']);
            }
            $attributes['assigned_doctor_user_id'] = $pick['doctorId'];
            $attributes['doctor_source'] = 'auto';
            $attributes['doctor_reason_code'] = $pick['reason'];

            return $attributes;
        }
        // Only doctors on today's roster may be chosen, by hand too: a request naming anyone else is refused here, not only hidden.
        if (! in_array($chosen, array_column($pick['list'], 'id'), true)) {
            throw ValidationException::withMessages(['assigned_doctor_user_id' => "Choose a doctor who is on today's roster."]);
        }
        if ($pick['doctorId'] === null || $chosen === $pick['doctorId']) {
            $attributes['doctor_source'] = 'manual';
            $attributes['doctor_reason_code'] = $chosen === $pick['doctorId'] ? $pick['reason'] : 'no_recommendation';

            return $attributes;
        }
        $reason = $attributes['doctor_override_reason'] ?? null;
        if (! in_array($reason, DoctorAssignmentService::OVERRIDE_REASONS, true)) {
            throw ValidationException::withMessages(['doctor_override_reason' => 'Pick a reason to continue.']);
        }
        $attributes['doctor_source'] = 'override';
        $attributes['doctor_reason_code'] = 'ca_override_'.$reason;

        return $attributes;
    }

    /** The flag goes through CallHoldService (its permission, locks, retry record and audit), inside this transaction. */
    private function markNotReady(User $actor, Visit $visit, string $registrationKey): void
    {
        $entry = QueueEntry::query()->where('visit_id', $visit->id)->where('status', QueueEntry::STATUS_WAITING)->first();
        if (! $entry) {
            throw ValidationException::withMessages(['not_ready' => 'Only a consultation you send to waiting can be marked not ready to call.']);
        }
        $this->callHolds->change($actor, $visit->fresh() ?? $visit, [
            'expected_branch_id' => $entry->branch_id,
            'queue_lock_version' => $entry->lock_version,
            'reason_code' => 'awaiting_panel_confirmation',
            'idempotency_key' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'kpone:register-not-ready:'.$registrationKey)->toString(),
        ], false);
    }

    private function send(User $actor, Visit $visit): ?string
    {
        $branch = $this->branches->activeBranch($actor);

        // A replay of an earlier registration, or a visit that already has its entry (in any state), is left as it is.
        $consultation = QueueEntry::query()->where('visit_id', $visit->id)->first();
        $otc = OtcQueueEntry::query()->where('visit_id', $visit->id)->first();
        if ($consultation) {
            return $consultation->status === QueueEntry::STATUS_WAITING
                ? QueueNumberFormat::format($consultation->queue_number) : null;
        }
        if ($otc) {
            return $otc->status === OtcQueueEntry::STATUS_WAITING
                ? QueueNumberFormat::format($otc->queue_number, QueueNumberFormat::OTC) : null;
        }

        // "Registers only" must be true at THIS branch: queueing needs its permission and a selectable active branch.
        if (! $branch || $visit->status !== Visit::STATUS_REGISTERED
            || ! $actor->can('queue.enter.branch') || ! $this->branches->canSelect($actor, $branch)) {
            return null;
        }

        if ($visit->visit_type === 'otc') {
            $entry = $this->otcQueue->enter($actor, $visit, ['expected_branch_id' => $branch->id]);

            return QueueNumberFormat::format($entry->queue_number, QueueNumberFormat::OTC);
        }

        $entry = $this->queue->enter($actor, $visit, [
            'expected_branch_id' => $branch->id,
            'visit_lock_version' => $visit->lock_version,
        ]);

        return QueueNumberFormat::format($entry->queue_number);
    }
}
