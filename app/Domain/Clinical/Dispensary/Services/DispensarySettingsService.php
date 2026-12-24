<?php

namespace App\Domain\Clinical\Dispensary\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\BranchDispensarySetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Owner, 23 Dec 2026: the doctor's check (DSP-23) is removed; this keeps the allergy question switch.
 * DSP-23 (owner answer 12 = A) was the per-branch "doctor checks prepared medicine" switch. The Director and that branch's
 * CA Supervisor turn it on or off; each change is versioned and recorded. A missing row counts as off.
 */
final class DispensarySettingsService
{
    public const PERMISSION = 'dispensary.settings.manage.branch';

    public function __construct(private BranchAccessService $branches, private AuditRecorder $audit) {}

    /** Clinic operation (owner, 20 Dec 2026): the CA must record the patient's allergy answer before Complete. Read under a shared lock. */
    public function lockedAllergyQuestionRequired(Branch $branch): bool
    {
        return (bool) BranchDispensarySetting::query()->where('branch_id', $branch->id)->sharedLock()->value('allergy_question_required');
    }

    public function allergyQuestionRequired(Branch $branch): bool
    {
        return (bool) BranchDispensarySetting::query()->where('branch_id', $branch->id)->value('allergy_question_required');
    }

    /**
     * CL3 adds lastChanged, read only: who last turned the switch and when (branch time), from the setting row itself.
     * Null until someone has changed it (the starting "off" row has no person).
     *
     * @return array{allergyQuestionRequired: bool, lockVersion: int, lastChanged: array{by: ?string, at: string}|null}
     */
    public function current(Branch $branch): array
    {
        $row = BranchDispensarySetting::query()->where('branch_id', $branch->id)->first();
        $changed = null;
        if ($row !== null && $row->updated_by_user_id !== null && $row->updated_at !== null) {
            $changed = [
                'by' => User::query()->whereKey($row->updated_by_user_id)->where('organisation_id', $branch->organisation_id)->value('name'),
                'at' => CarbonImmutable::parse($row->updated_at)->setTimezone($branch->timezone)->format('j M Y, g:i A'),
            ];
        }

        return ['allergyQuestionRequired' => (bool) $row?->allergy_question_required, 'lockVersion' => $row ? $row->lock_version : 1, 'lastChanged' => $changed];
    }

    /** @param array<string, mixed> $input */
    public function setDoctorCheck(User $actor, array $input): BranchDispensarySetting
    {
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'],
            // Owner, 23 Dec 2026: the doctor's check is removed, so only the allergy question (20 Dec 2026) can be set.
            'doctor_check_required' => ['prohibited'],
            'allergy_question_required' => ['required', 'boolean'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'retry_key' => ['required', 'uuid'],
        ])->validate();

        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);
        if ((int) $data['expected_branch_id'] !== $branch->id) {
            throw ValidationException::withMessages(['expected_branch_id' => 'The active branch changed. Review and retry.']);
        }
        $field = 'allergy_question_required';
        $on = (bool) $data[$field];

        return DB::transaction(function () use ($actor, $branch, $data, $on, $field): BranchDispensarySetting {
            $locked = User::query()->whereKey($actor->id)->where('organisation_id', $branch->organisation_id)->lockForUpdate()->firstOrFail();
            $locked->load(['roles.permissions', 'permissions']);
            if (! $locked->is_active || ! $locked->can(self::PERMISSION) || (! $locked->hasRole('director') && ! $this->branches->hasEffectiveAssignment($locked, $branch))) {
                throw new AuthorizationException('You may not change this branch\'s Dispensary settings.');
            }

            DB::table('branch_dispensary_settings')->insertOrIgnore([
                'organisation_id' => $branch->organisation_id, 'branch_id' => $branch->id,
                'doctor_check_required' => false, 'allergy_question_required' => false, 'lock_version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $row = BranchDispensarySetting::query()->where('branch_id', $branch->id)->lockForUpdate()->firstOrFail();
            if ($row->last_retry_key === $data['retry_key'] && $row->updated_by_user_id === $locked->id && $row->{$field} === $on) {
                return $row;
            }
            if ($row->lock_version !== (int) $data['lock_version']) {
                throw ValidationException::withMessages([$field => 'These settings changed. Reload and review the latest state.']);
            }
            if ($row->{$field} === $on) {
                return $row;
            }

            $row->forceFill([
                $field => $on, 'lock_version' => $row->lock_version + 1,
                'updated_by_user_id' => $locked->id, 'last_retry_key' => $data['retry_key'],
            ])->save();
            if ($this->audit->record('dispensary.settings_changed', $row, [$field => $on, 'record_version' => $row->lock_version], $locked, $branch) === null) {
                abort(503);
            }

            return $row;
        }, 3);
    }
}
