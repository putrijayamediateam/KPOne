<?php

namespace App\Domain\Visit\FollowUps;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Clinical\Models\ClinicalEncounter;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Patient\Services\VisitWhatsAppEligibility;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitReasonService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Clinic operation (owner, 21 Dec 2026): follow-ups. The attending doctor sets "come back in 3 days, a week or a month"
 * on the consultation (encounters.update.own); the front desk (visits.create.branch) sees Follow-ups due and records
 * Contacted, Didn't come or Contact again. "Came" is read from a later visit of the same patient, never stored.
 * Setting the same value again changes nothing, so a retried request is harmless without a separate key.
 */
class FollowUpService
{
    public const MANAGE_PERMISSION = 'visits.create.branch';

    public const SET_PERMISSION = 'encounters.update.own';

    public function __construct(
        private BranchAccessService $branches,
        private AuditRecorder $audit,
        private VisitReasonService $reasons,
    ) {}

    /** @return array{days: int, dueOn: string, status: string, lockVersion: int}|null */
    public function forEncounter(Visit $visit): ?array
    {
        $followUp = VisitFollowUp::query()->where('visit_id', $visit->id)->first();

        return $followUp ? [
            'days' => $followUp->days, 'dueOn' => $followUp->due_on->toDateString(),
            'status' => $followUp->status, 'lockVersion' => $followUp->lock_version,
        ] : null;
    }

    /** @param array<string, mixed> $input */
    public function set(User $actor, Visit $visit, array $input): ?VisitFollowUp
    {
        $data = Validator::make($input, [
            'days' => ['nullable', 'integer', Rule::in(VisitFollowUp::DAYS)],
            'lock_version' => ['nullable', 'integer', 'min:1'],
            'expected_branch_id' => ['required', 'integer'],
        ])->validate();
        $branch = $this->branch($actor, (int) $data['expected_branch_id'], $visit->branch_id);
        if (! $actor->can(self::SET_PERMISSION)) {
            throw new AuthorizationException('Only the attending doctor sets a follow-up.');
        }

        return DB::transaction(function () use ($actor, $visit, $branch, $data): ?VisitFollowUp {
            $locked = Visit::query()->whereKey($visit->id)->where('organisation_id', $actor->organisation_id)
                ->where('branch_id', $branch->id)->lockForUpdate()->firstOrFail();
            $encounter = ClinicalEncounter::query()->where('visit_id', $locked->id)->lockForUpdate()->first();
            if (! $encounter || $encounter->attending_clinician_user_id !== $actor->id || $locked->status === Visit::STATUS_CANCELLED) {
                throw new AuthorizationException('Only the attending doctor sets a follow-up.');
            }
            $followUp = VisitFollowUp::query()->where('visit_id', $locked->id)->lockForUpdate()->first();
            if ($followUp && (int) ($data['lock_version'] ?? 0) !== $followUp->lock_version) {
                throw ValidationException::withMessages(['follow_up' => 'The follow-up changed after you opened it. Reload and try again.']);
            }
            $days = $data['days'] ?? null;
            if ($days === null) {
                if (! $followUp) {
                    return null;
                }
                if ($followUp->status !== VisitFollowUp::STATUS_OPEN) {
                    throw ValidationException::withMessages(['follow_up' => 'The front desk has already contacted this patient, so the follow-up stays.']);
                }
                $this->audit->record('visit.follow_up.removed', $locked, ['days' => $followUp->days], $actor, $branch);
                $followUp->delete();

                return null;
            }
            $dueOn = now()->setTimezone($branch->timezone)->addDays((int) $days)->toDateString();
            if ($followUp && $followUp->days === (int) $days) {
                return $followUp;
            }
            $followUp ??= new VisitFollowUp;
            $followUp->forceFill([
                'organisation_id' => $locked->organisation_id, 'branch_id' => $locked->branch_id,
                'patient_id' => $locked->patient_id, 'visit_id' => $locked->id, 'days' => (int) $days, 'due_on' => $dueOn,
                'set_by_user_id' => $actor->id, 'lock_version' => $followUp->exists ? $followUp->lock_version + 1 : 1,
            ])->save();
            $this->audit->record('visit.follow_up.set', $locked, ['days' => (int) $days, 'due_on' => $dueOn], $actor, $branch);

            return $followUp;
        });
    }

    /** @param array<string, mixed> $input */
    public function mark(User $actor, VisitFollowUp $followUp, array $input): VisitFollowUp
    {
        $data = Validator::make($input, [
            'action' => ['required', Rule::in(['contacted', 'no_show', 'reopen'])],
            'lock_version' => ['required', 'integer', 'min:1'],
            'expected_branch_id' => ['required', 'integer'],
        ])->validate();
        $branch = $this->branch($actor, (int) $data['expected_branch_id'], $followUp->branch_id);
        if (! $actor->can(self::MANAGE_PERMISSION)) {
            throw new AuthorizationException('You may not change follow-ups.');
        }
        $status = ['contacted' => VisitFollowUp::STATUS_CONTACTED, 'no_show' => VisitFollowUp::STATUS_NO_SHOW, 'reopen' => VisitFollowUp::STATUS_OPEN][$data['action']];

        return DB::transaction(function () use ($actor, $followUp, $branch, $data, $status): VisitFollowUp {
            $locked = VisitFollowUp::query()->whereKey($followUp->id)->where('organisation_id', $actor->organisation_id)
                ->where('branch_id', $branch->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === $status) {
                return $locked;
            }
            if ($locked->lock_version !== (int) $data['lock_version']) {
                throw ValidationException::withMessages(['follow_up' => 'Someone else changed this follow-up. Reload and try again.']);
            }
            if ($this->came($locked)) {
                throw ValidationException::withMessages(['follow_up' => 'This patient has already come back.']);
            }
            $locked->forceFill([
                'status' => $status, 'status_changed_at' => now()->utc(), 'status_changed_by_user_id' => $actor->id,
                'lock_version' => $locked->lock_version + 1,
            ])->save();
            $this->audit->record('visit.follow_up.status_changed', $locked, ['status' => $status], $actor, $branch);

            return $locked;
        });
    }

    /**
     * The Follow-ups due list of the active branch, every tab counted.
     *
     * @return array{rows: list<array<string, mixed>>, counts: array<string, int>}
     */
    public function board(User $actor): array
    {
        if (! $actor->can(self::MANAGE_PERMISSION)) {
            throw new AuthorizationException('You may not see follow-ups.');
        }
        $branch = $this->branches->activeBranch($actor);
        if (! $branch) {
            return ['rows' => [], 'counts' => ['todo' => 0, 'wait' => 0, 'came' => 0, 'no' => 0]];
        }
        $today = now()->setTimezone($branch->timezone)->startOfDay();
        // shortcut: the newest 300 follow-ups of the branch; add paging once a branch keeps more open at once.
        $followUps = VisitFollowUp::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->with(['patient', 'visit.reasonAssignments.reason', 'visit.patient', 'setBy:id,name', 'statusChangedBy:id,name'])
            ->orderByDesc('due_on')->limit(300)->get();
        $later = $this->laterVisits($followUps);
        $rows = array_values($followUps->map(function (VisitFollowUp $f) use ($actor, $branch, $today, $later): array {
            $next = $later[$f->id] ?? null;
            $tab = $next ? 'came' : ['open' => 'todo', 'contacted' => 'wait', 'no_show' => 'no'][$f->status];
            $diff = (int) $today->diffInDays($f->due_on->copy()->startOfDay(), false);
            $reason = $this->reasons->presentation($f->visit);

            return [
                'id' => $f->id, 'tab' => $tab, 'status' => $f->status, 'lockVersion' => $f->lock_version,
                'patientName' => $f->patient->full_name, 'patientNumber' => $f->patient->patient_number,
                'ageYears' => $f->patient->date_of_birth?->age, 'sex' => $f->patient->sex,
                'dueOn' => $f->due_on->toDateString(),
                'dueLabel' => match (true) {
                    $diff === 0 => 'Today', $diff === 1 => 'Tomorrow', $diff === -1 => 'Yesterday',
                    $diff > 1 => "In {$diff} days", default => abs($diff).' days ago',
                },
                'dueTone' => $diff <= 0 ? 'red' : ($diff === 1 ? 'amber' : 'grey'),
                'reason' => $reason['primary'] ?? $reason['legacy'] ?? null,
                'days' => $f->days, 'fromVisit' => $f->visit->visit_number,
                'fromVisitOn' => $f->visit->registered_at->setTimezone($branch->timezone)->format('j M Y'),
                'setBy' => $f->setBy->name,
                'changedBy' => $f->statusChangedBy?->name,
                'changedAt' => $f->status_changed_at?->setTimezone($branch->timezone)
                    ->format($f->status_changed_at->setTimezone($branch->timezone)->isSameDay($today) ? 'g:i A' : 'j M'),
                'cameVisit' => $next,
                'canWhatsapp' => VisitWhatsAppEligibility::allows($actor, $f->visit, $branch),
            ];
        })->sortBy('dueOn')->all());
        $counts = ['todo' => 0, 'wait' => 0, 'came' => 0, 'no' => 0];
        foreach ($rows as $row) {
            $counts[$row['tab']]++;
        }

        return ['rows' => $rows, 'counts' => $counts];
    }

    private function came(VisitFollowUp $followUp): bool
    {
        return $this->laterVisits(collect([$followUp])) !== [];
    }

    /**
     * The first later, not cancelled visit of each follow-up's patient: that patient came back.
     *
     * @param  Collection<int, VisitFollowUp>  $followUps
     * @return array<int, string>
     */
    private function laterVisits($followUps): array
    {
        if ($followUps->isEmpty()) {
            return [];
        }
        $visits = Visit::query()->whereIn('patient_id', $followUps->pluck('patient_id')->unique())
            ->where('status', '!=', Visit::STATUS_CANCELLED)->orderBy('id')->get(['id', 'patient_id', 'visit_number', 'registered_at']);
        $found = [];
        foreach ($followUps as $f) {
            // A visit registered after the doctor asked: one already open that day is not the patient coming back.
            $next = $visits->first(fn (Visit $v): bool => $v->patient_id === $f->patient_id && $v->id !== $f->visit_id
                && $v->registered_at->greaterThan($f->created_at));
            if ($next) {
                $found[$f->id] = $next->visit_number;
            }
        }

        return $found;
    }

    private function branch(User $actor, int $expected, int $owner): Branch
    {
        $branch = $this->branches->activeBranch($actor);
        if (! $branch || $branch->id !== $expected || $branch->id !== $owner) {
            throw ValidationException::withMessages(['expected_branch_id' => 'The active branch changed or does not own this follow-up. Review and retry.']);
        }

        return $branch;
    }
}
