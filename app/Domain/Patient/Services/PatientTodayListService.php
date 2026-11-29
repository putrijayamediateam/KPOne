<?php

namespace App\Domain\Patient\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Queue\Models\OtcQueueEntry;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\QueueNumberFormat;
use App\Domain\Visit\Models\Visit;
use App\Models\User;

/**
 * CL3 (owner decision 29 Nov, "Ya, max 8 pesakit hari ini"): the "Today at <branch>" list on the patient directory.
 * Read only. Same audience as the Registration board: the viewer needs `visits.view.branch` and sees only the
 * patients on today's boards (consultation and medicine-only queues) of their active branch, at most 8, newest
 * queued first. It carries the name, KP number, queue number and a status word; no IC, contact or clinical content.
 */
final class PatientTodayListService
{
    public const LIMIT = 8;

    public function __construct(private readonly BranchAccessService $branches) {}

    /** @return list<array{patientNumber: string, patientName: string, queueNumber: string, status: string}>|null */
    public function forActor(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);

        if ($branch === null
            || ! $actor->can('visits.view.branch')
            || ! $this->branches->canView($actor, $branch)) {
            return null;
        }

        $today = now($branch->timezone)->toDateString();
        $rows = [];

        $consultation = QueueEntry::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->where('operational_date', $today)
            ->whereHas('visit', fn ($query) => $query->where('status', '<>', Visit::STATUS_CANCELLED))
            ->with('visit.patient:id,patient_number,full_name')
            ->orderByDesc('queued_at')
            ->limit(self::LIMIT)
            ->get();
        foreach ($consultation as $entry) {
            $rows[] = [$entry->queued_at, $entry->visit->patient->patient_number, $entry->visit->patient->full_name,
                QueueNumberFormat::format($entry->queue_number), $this->status($entry->status)];
        }

        $otc = OtcQueueEntry::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->where('operational_date', $today)
            ->whereHas('visit', fn ($query) => $query->where('status', '<>', Visit::STATUS_CANCELLED))
            ->with('visit.patient:id,patient_number,full_name')
            ->orderByDesc('queued_at')
            ->limit(self::LIMIT)
            ->get();
        foreach ($otc as $entry) {
            $rows[] = [$entry->queued_at, $entry->visit->patient->patient_number, $entry->visit->patient->full_name,
                QueueNumberFormat::format($entry->queue_number, QueueNumberFormat::OTC), $this->status($entry->status)];
        }

        usort($rows, fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return array_values(array_map(fn (array $row): array => [
            'patientNumber' => $row[1],
            'patientName' => $row[2],
            'queueNumber' => $row[3],
            'status' => $row[4],
        ], array_slice($rows, 0, self::LIMIT)));
    }

    private function status(string $status): string
    {
        return match ($status) {
            QueueEntry::STATUS_WAITING => 'waiting',
            QueueEntry::STATUS_SERVING => 'serving',
            default => 'done',
        };
    }
}
