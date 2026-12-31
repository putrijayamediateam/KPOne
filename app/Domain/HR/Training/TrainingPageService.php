<?php

namespace App\Domain\HR\Training;

use App\Domain\HR\Records\Models\Worker;
use App\Domain\HR\Records\RecordPermissions;
use App\Domain\HR\Records\Services\RecordsPageService;
use App\Domain\HR\Records\Services\RecordSupport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Read side of training: every course and the hours by person for HR, and a person's own courses (no cost). */
final class TrainingPageService
{
    // shortcut: the newest 300 courses are listed, add a year filter to the list when a clinic passes that.
    private const LIST = 300;

    public function __construct(private TrainingService $trainings, private RecordsPageService $records, private RecordSupport $support) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(User $actor, array $query): array
    {
        $manages = $actor->can(RecordPermissions::MANAGE);
        $tabs = [...($manages ? ['records', 'hours'] : []), ...($actor->can(RecordPermissions::VIEW_OWN) ? ['my'] : [])];
        $tab = in_array($query['tab'] ?? null, $tabs, true) ? (string) $query['tab'] : $tabs[0];
        $today = $this->trainings->today((int) $actor->organisation_id);
        $years = $manages ? $this->years((int) $actor->organisation_id, (int) substr($today, 0, 4)) : [];
        $year = filter_var($query['year'] ?? null, FILTER_VALIDATE_INT);

        return ['tab' => $tab, 'today' => $today,
            ...($tab === 'records' ? $this->list($actor) : []),
            ...($tab === 'hours' ? $this->hours($actor, in_array($year, $years, true) ? $year : (int) substr($today, 0, 4), $years) : []),
            ...($tab === 'my' ? $this->mine($actor) : []),
        ];
    }

    /** @return list<array<string, mixed>> one person's courses, newest first; no cost */
    public function forWorker(Worker $worker): array
    {
        return array_values(TrainingParticipant::query()->where('worker_id', $worker->id)->where('status', '<>', 'removed')
            ->whereHas('training', fn (Builder $q) => $q->whereNull('cancelled_at'))->with(['training', 'document'])->get()
            ->sortByDesc(fn (TrainingParticipant $p): string => $p->training->held_on->toDateString())
            ->map(fn (TrainingParticipant $p): array => ['id' => $p->training->public_id, 'title' => $p->training->title, 'provider' => $p->training->provider,
                'heldOn' => $p->training->held_on->toDateString(), 'hours' => (float) $p->training->hours, 'status' => $p->status, 'documentId' => $p->document?->public_id])->all());
    }

    /** @return array<string, mixed> */
    private function mine(User $actor): array
    {
        $worker = Worker::query()->where('organisation_id', $actor->organisation_id)->where('user_id', $actor->id)->first();

        return ['my' => ['workerId' => $worker?->public_id, 'rows' => $worker === null ? [] : $this->forWorker($worker)]];
    }

    /** @return array<string, mixed> */
    private function list(User $actor): array
    {
        $people = $this->people($actor);
        $about = array_column($people, null, 'id');
        $rows = Training::query()->where('organisation_id', $actor->organisation_id)->with(['participants.worker.user.roles', 'participants.document'])
            ->orderByDesc('held_on')->orderByDesc('id')->limit(self::LIST)->get();

        return ['trainings' => $rows->map(fn (Training $t): array => [
            'id' => $t->public_id, 'title' => $t->title, 'type' => $t->type, 'provider' => $t->provider, 'heldOn' => $t->held_on->toDateString(), 'hours' => (float) $t->hours,
            'costSen' => $t->cost_sen, 'hrdClaimable' => $t->hrd_claimable, 'cancelled' => $t->cancelled_at !== null, 'lockVersion' => $t->lock_version,
            'participants' => $t->participants->sortBy(fn (TrainingParticipant $p): string => mb_strtolower($p->worker->name()))->values()->map(fn (TrainingParticipant $p): array => ['id' => $p->public_id, 'workerId' => $p->worker->public_id, 'name' => $p->worker->name(),
                'role' => $about[$p->worker->public_id]['role'] ?? '', 'status' => $p->status, 'documentId' => $p->document?->public_id,
                'refusal' => $p->worker->user === null ? null : $this->support->refusalFor($actor, $p->worker->user)])->all(),
        ])->all(), 'people' => array_values(array_filter($people, fn (array $p): bool => $p['status'] !== 'ended')), 'types' => TrainingService::TYPES];
    }

    /**
     * @param  list<int>  $years
     * @return array<string, mixed> attended hours of everyone still employed
     */
    private function hours(User $actor, int $year, array $years): array
    {
        $sums = DB::table('hr_training_participants as p')->join('hr_trainings as t', 't.id', '=', 'p.training_id')->join('hr_workers as w', 'w.id', '=', 'p.worker_id')
            ->where('p.organisation_id', $actor->organisation_id)->where('p.status', 'attended')->whereNull('t.cancelled_at')->whereYear('t.held_on', $year)
            ->groupBy('w.public_id')->selectRaw('w.public_id, count(*) as courses, sum(t.hours) as hours')->get()->keyBy('public_id');
        $rows = array_map(fn (array $p): array => [...$p, 'courses' => (int) ($sums->get($p['id'])->courses ?? 0), 'hours' => (float) ($sums->get($p['id'])->hours ?? 0)],
            array_values(array_filter($this->people($actor), fn (array $p): bool => $p['status'] !== 'ended')));
        usort($rows, fn (array $a, array $b): int => [$b['hours'], mb_strtolower($a['name'])] <=> [$a['hours'], mb_strtolower($b['name'])]);

        return ['hours' => ['year' => $year, 'years' => $years, 'rows' => $rows]];
    }

    /** @return list<array{id: string, name: string, role: string, branch: string|null, status: string}> everyone with a staff file, by name */
    private function people(User $actor): array
    {
        return array_values(array_map(fn (array $r): array => ['id' => $r['id'], 'name' => $r['name'], 'role' => $r['role'], 'branch' => $r['branch'], 'status' => $r['status']],
            $this->records->fileList($actor)['rows']));
    }

    /** @return list<int> newest first */
    private function years(int $organisationId, int $current): array
    {
        $first = Training::query()->where('organisation_id', $organisationId)->min('held_on');

        return range($current, min($current, $first === null ? $current : (int) substr((string) $first, 0, 4)));
    }
}
