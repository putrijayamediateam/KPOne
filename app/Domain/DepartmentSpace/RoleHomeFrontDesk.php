<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\QueueNumberFormat;
use App\Domain\Queue\Treatment\TreatmentStep;
use App\Domain\Queue\Treatment\TreatmentStepService;
use App\Domain\Visit\Services\VisitDirectoryService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * CL3 CA home (owner, 29 Nov 2026: "look exactly like the demo"): the "Right now at <branch>" card for the Clinic Assistant. Read only,
 * never cached, built from the services the Registration board, Queue board and Dispensary list already use, each behind that page's
 * own permission and the active branch, so a figure the CA could not open there is null here. A patient shows only as a queue number
 * and a short name; a doctor only by the name the board already prints.
 */
final class RoleHomeFrontDesk
{
    public function __construct(
        private BranchAccessService $branches,
        private FrontDeskSpace $frontDesk,
        private PharmacySpace $pharmacy,
        private VisitDirectoryService $visits,
    ) {}

    /**
     * @return array{branchName: string, waiting: array{count: int, averageMinutes: int|null, longestMinutes: int|null, rows: list<array{queueNumber: string|null, patient: string, doctor: string|null, minutes: int, notReady: string|null, href: string}>}|null, withDoctor: array{count: int, doctors: list<string>}|null, inTreatment: array{count: int, first: string|null}|null, dispensary: array{count: int, inProgress: int}|null, toPay: array{count: int}|null, toTriage: array{count: int, href: string}|null, qr: array{total: int, href: string}|null, boardHref: string|null}|null
     */
    public function for(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null || ! $actor->is_active) {
            return null;
        }

        $waiting = null;
        $withDoctor = null;
        $toTriage = null;
        $board = $this->frontDesk->waiting($actor);
        if ($board !== null) {
            $minutes = array_map(fn (array $r): int => (int) $r['minutes'], $board['all']);
            $waiting = [
                'count' => (int) ($board['counts']['waiting'] ?? count($board['all'])),
                'averageMinutes' => $minutes === [] ? null : (int) round(array_sum($minutes) / count($minutes)),
                'longestMinutes' => $minutes === [] ? null : max($minutes),
                'rows' => array_map(fn (array $r): array => [
                    'queueNumber' => $r['queueNumber'] ?? null,
                    'patient' => (string) $r['patient'],
                    'doctor' => $r['doctor'] ?? null,
                    'minutes' => (int) $r['minutes'],
                    'notReady' => $r['notReady'] ?? null,
                    'href' => (string) $r['href'],
                ], array_slice($board['all'], 0, 10)),
            ];
            $serving = $this->visits->search($actor, ['board_status' => 'serving']);
            $rows = $serving['data'] instanceof Collection ? $serving['data']->all() : (array) $serving['data'];
            $doctors = array_values(array_unique(array_filter(array_map(fn (array $r): ?string => $r['doctorName'] ?? null, $rows))));
            $withDoctor = ['count' => (int) ($board['counts']['serving'] ?? count($rows)), 'doctors' => array_slice($doctors, 0, 3)];
            // The board's own Triage tab count, present only for people who may record triage.
            $toTriage = isset($serving['tabCounts']['triage']) ? (int) $serving['tabCounts']['triage'] : null;
        }

        $inTreatment = null;
        if ($actor->can('queue.view.branch')) {
            $entries = QueueEntry::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                ->whereDate('operational_date', CarbonImmutable::now($branch->timezone)->toDateString())
                ->where('status', QueueEntry::STATUS_SERVING)->get(['id', 'queue_number']);
            $steps = $entries->isEmpty() ? collect() : TreatmentStep::query()->where('organisation_id', $actor->organisation_id)
                ->whereIn('queue_entry_id', $entries->pluck('id')->all())->whereNull('closed_at')
                ->where('state', TreatmentStep::STATE_STARTED)->orderBy('started_at')->get(['queue_entry_id', 'step_code', 'started_at']);
            $first = $steps->first();
            $firstText = null;
            if ($first !== null) {
                $entry = $entries->firstWhere('id', $first->queue_entry_id);
                $firstText = trim(($entry ? QueueNumberFormat::format($entry->queue_number).' ' : '')
                    .strtolower(TreatmentStepService::STEPS[$first->step_code] ?? 'treatment')
                    .' since '.$first->started_at->setTimezone($branch->timezone)->format('H:i'));
            }
            $inTreatment = ['count' => $steps->pluck('queue_entry_id')->unique()->count(), 'first' => $firstText];
        }

        $dispense = $this->pharmacy->toDispense($actor);
        $dispensary = $dispense === null ? null : [
            'count' => (int) $dispense['total'],
            'inProgress' => (int) ($dispense['inProgress'] ?? 0),
        ];

        $billing = $this->frontDesk->awaitingBilling($actor);

        return [
            'branchName' => $branch->name,
            'waiting' => $waiting,
            'withDoctor' => $withDoctor,
            'inTreatment' => $inTreatment,
            'dispensary' => $dispensary,
            'toPay' => $billing === null ? null : ['count' => (int) $billing['total']],
            'toTriage' => $toTriage === null ? null : ['count' => $toTriage, 'href' => route('registration.index', ['tab' => 'triage'], absolute: false)],
            'qr' => $this->frontDesk->qrPending($actor),
            'boardHref' => $actor->can('visits.view.branch') ? route('registration.index', absolute: false) : null,
        ];
    }
}
