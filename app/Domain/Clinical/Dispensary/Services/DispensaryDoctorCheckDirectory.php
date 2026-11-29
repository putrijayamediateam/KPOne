<?php

namespace App\Domain\Clinical\Dispensary\Services;

use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Dispensary\Models\DispensaryDoctorCheck;
use App\Domain\Clinical\Dispensary\Models\DispensaryItem;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * DSP-23: read-only projections for the doctor's check.
 *
 * - waiting(): the branch list "Waiting for doctor's check" for a CA Supervisor who may check instead (13 = B).
 * - latestSendBack(): the doctor's last Send back on a case, for the warning box at the top of the CA's page.
 *
 * Notes are encrypted and shown only to staff who already see the case; they never reach audit.
 */
final class DispensaryDoctorCheckDirectory
{
    public const LIMIT = 50;

    public function __construct(private DispensaryListService $list) {}

    /**
     * CL3 adds, read only: each row's queue number and medicine counts (the lines given on the latest handoff, as the
     * Dispensary list counts them, and how many of those are controlled), and the longest wait across every waiting
     * case in the branch, not only the rows shown.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, longestWaitMinutes: ?int}
     */
    public function waiting(User $actor, Branch $branch): array
    {
        $query = DispensaryCase::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->where('status', DispensaryCase::STATUS_AWAITING_DOCTOR_CHECK);
        $total = (clone $query)->count();
        $oldest = (clone $query)->min('sent_for_check_at');
        $now = now()->utc();
        $given = fn ($items) => $items->where('status', '!=', DispensaryItem::STATUS_NOT_DISPENSED);
        $cases = $query->orderBy('sent_for_check_at')->orderBy('id')->limit(self::LIMIT)
            ->with([
                'visit:id,patient_id,visit_number,assigned_doctor_user_id', 'visit.patient:id,full_name,patient_number', 'visit.assignedDoctor:id,name',
                // reorder(): the relation already sorts attempts ascending; the latest handoff must come first.
                'handoffs' => fn ($q) => $q->reorder('attempt_number', 'desc')->withCount([
                    'items as given_count' => $given,
                    'items as controlled_count' => fn ($items) => $given($items)->whereHas('catalogueItem', fn ($m) => $m->where('is_controlled', true)),
                ]),
            ])->get();
        $senders = User::query()->whereIn('id', $cases->pluck('sent_for_check_by_user_id')->filter()->unique())->pluck('name', 'id');
        $numbers = $this->list->queueNumbers(array_values($cases->map(fn (DispensaryCase $case): int => (int) $case->visit_id)->all()));

        $rows = [];
        foreach ($cases as $case) {
            $handoff = $case->handoffs->first();
            $rows[] = [
                'publicId' => $case->public_id,
                'queueNumber' => $numbers[$case->visit_id] ?? null,
                'medicineCount' => (int) ($handoff?->getAttribute('given_count') ?? 0),
                'controlledCount' => (int) ($handoff?->getAttribute('controlled_count') ?? 0),
                'waitingMinutes' => $case->sent_for_check_at === null ? null : max(0, (int) CarbonImmutable::parse($case->sent_for_check_at)->diffInMinutes($now)),
                'url' => route('dispensary.show', $case),
                'patient' => $case->visit->patient->full_name,
                'patientNumber' => $case->visit->patient->patient_number,
                'visitNumber' => $case->visit->visit_number,
                'doctor' => $case->visit->assignedDoctor?->name,
                'sentBy' => $case->sent_for_check_by_user_id === null ? null : (string) $senders->get($case->sent_for_check_by_user_id),
                'sentAt' => $this->time($case->sent_for_check_at, $branch),
                'sentAtIso' => $case->sent_for_check_at?->toIso8601String(),
                'preparedByYou' => $case->sent_for_check_by_user_id === $actor->id || $case->current_handler_user_id === $actor->id,
            ];
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'longestWaitMinutes' => $oldest === null ? null : max(0, (int) CarbonImmutable::parse($oldest)->diffInMinutes($now)),
        ];
    }

    /**
     * Daniel (DSP-23 look, change 4): after a CA Supervisor checks instead of the doctor, the case, the CA and the
     * doctor all see who checked, instead of whom, when and why. Null when the doctor checked or nobody has yet.
     *
     * @return array{outcome: string, by: ?string, doctor: ?string, at: ?string, overrideReason: ?string, overrideNote: ?string}|null
     */
    public function supervisorCheck(DispensaryCase $case, Branch $branch): ?array
    {
        $check = DispensaryDoctorCheck::query()->where('dispensary_case_id', $case->id)->where('checked_as', DispensaryDoctorCheck::AS_SUPERVISOR)->orderByDesc('id')->first();
        if (! $check) {
            return null;
        }
        $case->loadMissing('visit.assignedDoctor:id,name');

        return [
            'outcome' => $check->outcome,
            'by' => User::query()->whereKey($check->checked_by_user_id)->value('name'),
            'doctor' => $case->visit->assignedDoctor?->name,
            'at' => $this->time($check->checked_at, $branch),
            'overrideReason' => $check->override_reason,
            'overrideNote' => $check->override_note_encrypted,
        ];
    }

    /** @return array{reason: string, note: ?string, by: ?string, at: ?string, checkedAs: string}|null */
    public function latestSendBack(DispensaryCase $case, Branch $branch): ?array
    {
        if ($case->status !== DispensaryCase::STATUS_DISPENSING || $case->doctor_check_required !== true) {
            return null;
        }
        $check = DispensaryDoctorCheck::query()->where('dispensary_case_id', $case->id)->orderByDesc('id')->first();
        if (! $check || $check->outcome !== DispensaryDoctorCheck::OUTCOME_SENT_BACK) {
            return null;
        }

        return [
            'reason' => (string) $check->reason,
            'note' => $check->note_encrypted,
            'by' => User::query()->whereKey($check->checked_by_user_id)->value('name'),
            'at' => $this->time($check->checked_at, $branch),
            'checkedAs' => $check->checked_as,
        ];
    }

    /** "10:42" today, otherwise "20 Nov 2026, 10:42" (Daniel, note 5). */
    public function time(mixed $value, Branch $branch): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $local = CarbonImmutable::parse($value)->setTimezone($branch->timezone);

        return $local->isSameDay(now()->setTimezone($branch->timezone)) ? $local->format('g:i A') : $local->format('j M Y, g:i A');
    }
}
