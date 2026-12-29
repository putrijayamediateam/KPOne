<?php

namespace App\Domain\HR\Training;

use App\Domain\HR\Claims\Services\ClaimService;
use App\Domain\HR\Records\Models\Document;
use App\Domain\HR\Records\Models\EmploymentPeriod;
use App\Domain\HR\Records\Models\Worker;
use App\Domain\HR\Records\RecordPermissions;
use App\Domain\HR\Records\Services\DocumentService;
use App\Domain\HR\Records\Services\RecordSupport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Training records (owner, 28 Dec 2026, HR prototype idea 18). Whoever manages staff files keeps them. Anyone with a
 * staff file can be put on a course; attendance and certificates follow the staff file rule, so nobody records their own
 * and only a Director records a Director's. Every write locks the course, then the people on it.
 */
final class TrainingService
{
    public const TYPES = ['in_house' => 'In-house', 'external' => 'External course', 'online' => 'Online'];

    public function __construct(private RecordSupport $support, private DocumentService $documents) {}

    /** @param array<string, mixed> $input a new course with its people, or changed details of one */
    public function save(User $actor, ?string $trainingId, array $input): Training
    {
        $values = $this->details($input, $trainingId === null && ($input['workers'] ?? []) === []);
        $people = $trainingId === null ? $this->ids($input['workers'] ?? null) : [];

        return $this->write($actor, $trainingId, $input, $trainingId === null ? 'added' : 'changed', [$values, $people], function (User $actor, ?Training $training) use ($values, $people): Training {
            if ($training === null) {
                $training = new Training;
                $training->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $actor->organisation_id, 'created_by_user_id' => $actor->id, 'lock_version' => 0]);
            } elseif ($values['held_on'] > $this->today($actor->organisation_id) && $training->participants()->where('status', '<>', 'registered')->exists()) {
                throw ValidationException::withMessages(['held_on' => 'Attendance is already recorded, so the date cannot be in the future.']);
            }
            $training->forceFill($values);
            $training->save();
            $this->join($actor, $training, $people);

            return $training;
        });
    }

    /** @param array<string, mixed> $input */
    public function addPeople(User $actor, string $trainingId, array $input): Training
    {
        $people = $this->ids($input['workers'] ?? null);

        return $this->write($actor, $trainingId, $input, 'people_added', $people, function (User $actor, Training $training) use ($people): Training {
            $this->join($actor, $training, $people);

            return $training;
        });
    }

    /** @param array<string, mixed> $input someone put on the course by mistake, before attendance is recorded */
    public function removePerson(User $actor, string $trainingId, string $participantId, array $input): Training
    {
        return $this->write($actor, $trainingId, $input, 'person_removed', $participantId, function (User $actor, Training $training) use ($participantId): Training {
            $participant = $training->participants()->where('public_id', $participantId)->lockForUpdate()->firstOrFail();
            if ($participant->status !== 'registered') {
                throw ValidationException::withMessages(['training' => 'Attendance is already recorded for this person.']);
            }
            if ($training->participants()->count() === 1) {
                throw ValidationException::withMessages(['training' => 'This is the only participant. Cancel the training instead.']);
            }
            $participant->forceFill(['status' => 'removed'])->save();

            return $training;
        });
    }

    /** @param array<string, mixed> $input marks: participant id => attended or absent */
    public function attendance(User $actor, string $trainingId, array $input): Training
    {
        $marks = is_array($input['marks'] ?? null) ? $input['marks'] : [];
        ksort($marks);
        if ($marks === [] || array_diff($marks, ['attended', 'absent']) !== []) {
            throw ValidationException::withMessages(['marks' => 'Choose Attended or Absent for at least one person.']);
        }

        return $this->write($actor, $trainingId, $input, 'attendance', $marks, function (User $actor, Training $training) use ($marks): Training {
            if ($training->held_on->toDateString() > $this->today($actor->organisation_id)) {
                throw ValidationException::withMessages(['marks' => 'Attendance opens on the training date.']);
            }
            /** @var Collection<int, TrainingParticipant> $rows */
            $rows = $training->participants()->whereIn('public_id', array_keys($marks))->with(['worker.user', 'document'])->lockForUpdate()->get();
            if ($rows->count() !== count($marks)) {
                throw ValidationException::withMessages(['marks' => 'The participants have changed. Reload the page.']);
            }
            foreach ($rows as $row) {
                $mark = $marks[$row->public_id];
                if ($row->status === $mark) {
                    continue;
                }
                $this->support->assertManages($actor, $row->worker);
                if ($mark === 'absent' && $row->document !== null) {
                    throw ValidationException::withMessages(['marks' => $row->worker->name().' has a certificate for this training. Remove it from the staff file first.']);
                }
                $row->forceFill(['status' => $mark, 'document_id' => $mark === 'absent' ? null : $row->document_id, 'marked_by_user_id' => $actor->id, 'marked_at' => now()->utc()])->save();
            }

            return $training;
        });
    }

    /**
     * Stores the certificate in the person's staff file. A replaced one is marked removed there, and its file goes after
     * the commit.
     *
     * @param  array{content:string, kind:string, bytes:int, sha256:string}  $prepared
     * @param  array<string, mixed>  $input
     */
    public function certificate(User $actor, string $trainingId, string $participantId, array $prepared, array $input): Training
    {
        $written = [];
        $replaced = null;
        try {
            $training = $this->write($actor, $trainingId, $input, 'certificate', [$participantId, $prepared['sha256']],
                function (User $actor, Training $training) use ($participantId, $prepared, &$written, &$replaced): Training {
                    $this->documents->forget($written);
                    $replaced = null;
                    $participant = $training->participants()->where('public_id', $participantId)->lockForUpdate()->firstOrFail();
                    if ($participant->status !== 'attended') {
                        throw ValidationException::withMessages(['file' => 'Record the attendance first.']);
                    }
                    $worker = Worker::query()->whereKey($participant->worker_id)->lockForUpdate()->firstOrFail();
                    $this->support->assertManages($actor, $worker);
                    $document = $this->documents->storeFor($actor, $worker, $prepared, 'certificate', $training->held_on->toDateString(), null, $written);
                    $old = $participant->document_id === null ? null : Document::query()->whereKey($participant->document_id)->where('status', 'active')->lockForUpdate()->first();
                    $participant->forceFill(['document_id' => $document->id])->save();
                    if ($old !== null) {
                        $replaced = $this->documents->removeLocked($actor, $worker, $old, 'wrong_file');
                    }

                    return $training;
                });
        } catch (\Throwable $e) {
            $this->documents->forget($written);
            throw $e;
        }
        if ($replaced !== null) {
            Storage::disk(DocumentService::DISK)->delete($replaced);
        }

        return $training;
    }

    /** @param array<string, mixed> $input a course that did not happen; one with recorded attendance stays */
    public function cancel(User $actor, string $trainingId, array $input): Training
    {
        return $this->write($actor, $trainingId, $input, 'cancelled', null, function (User $actor, Training $training): Training {
            if ($training->participants()->where('status', '<>', 'registered')->exists()) {
                throw ValidationException::withMessages(['training' => 'Attendance is already recorded, so this training cannot be cancelled.']);
            }
            $training->forceFill(['cancelled_at' => now()->utc(), 'cancelled_by_user_id' => $actor->id]);

            return $training;
        });
    }

    public function today(int $organisationId): string
    {
        $zone = DB::table('branches')->where('organisation_id', $organisationId)->where('is_active', true)->orderBy('id')->value('timezone');

        return CarbonImmutable::now(is_string($zone) ? $zone : 'UTC')->toDateString();
    }

    /**
     * Permission under lock, replay, the course lock and its version, the change, then one audit row.
     *
     * @param  array<string, mixed>  $input
     * @param  \Closure(User, Training): Training|\Closure(User, Training|null): Training  $change
     */
    private function write(User $actor, ?string $trainingId, array $input, string $event, mixed $what, \Closure $change): Training
    {
        $key = $this->support->key($input['idempotency_key'] ?? null);

        return DB::transaction(function () use ($actor, $trainingId, $input, $event, $what, $change, $key): Training {
            $actor = $this->support->lock($actor, RecordPermissions::MANAGE);
            $hash = $this->support->hash([$actor->id, $event, $trainingId, $what]);
            $find = fn (string $id) => Training::query()->where('organisation_id', $actor->organisation_id)->where('public_id', $id);
            if (($replay = $this->support->replay($actor, $key, "training_{$event}", $hash)) !== null) {
                return $find($replay)->firstOrFail();
            }
            $training = $trainingId === null ? null : $find($trainingId)->lockForUpdate()->firstOrFail();
            if ($training !== null) {
                $this->support->assertLock($training, $input);
                if ($training->cancelled_at !== null) {
                    throw ValidationException::withMessages(['training' => 'This training was cancelled.']);
                }
            }
            $training = $change($actor, $training);
            $training->forceFill(['lock_version' => $training->lock_version + 1])->save();
            $this->support->remember($actor, $key, "training_{$event}", $hash, $training->public_id);
            $this->support->audit->record("hr.training.{$event}", $training, ['participants' => $training->participants()->count()], $actor, null, $actor->organisation_id);

            return $training;
        }, 3);
    }

    /** @param list<string> $ids */
    private function join(User $actor, Training $training, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $workers = Worker::query()->where('organisation_id', $actor->organisation_id)->whereIn('public_id', $ids)->with('user')->get();
        $day = $training->held_on->toDateString();
        $left = EmploymentPeriod::query()->whereIn('worker_id', $workers->pluck('id')->all())->orderBy('starts_on')->get()->keyBy('worker_id')
            ->filter(fn (EmploymentPeriod $p): bool => $p->ends_on !== null && $p->ends_on->toDateString() < $day);
        if ($workers->count() !== count($ids)) {
            throw ValidationException::withMessages(['workers' => 'Choose people from the list.']);
        }
        foreach ($workers as $worker) {
            if ($left->has($worker->id)) {
                throw ValidationException::withMessages(['workers' => $worker->name().' is no longer employed on the training date.']);
            }
            $row = TrainingParticipant::query()->where('training_id', $training->id)->where('worker_id', $worker->id)->lockForUpdate()->first();
            if ($row !== null && $row->status !== 'removed') {
                throw ValidationException::withMessages(['workers' => $worker->name().' is already on this training.']);
            }
            $row ??= (new TrainingParticipant)->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $training->organisation_id, 'training_id' => $training->id, 'worker_id' => $worker->id]);
            $row->forceFill(['status' => 'registered'])->save();
        }
    }

    /** @return list<string> */
    private function ids(mixed $value): array
    {
        $ids = is_array($value) ? array_values(array_unique(array_filter($value, fn ($id): bool => is_string($id) && Str::isUuid($id)))) : [];
        if ($ids === []) {
            throw ValidationException::withMessages(['workers' => 'Choose at least one person.']);
        }
        sort($ids);

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{title: string, type: string, provider: string, held_on: string, hours: string, cost_sen: int, hrd_claimable: bool}
     */
    private function details(array $input, bool $noPeople): array
    {
        $errors = $noPeople ? ['workers' => 'Choose at least one person.'] : [];
        $text = function (string $field, int $max, string $message) use ($input, &$errors): string {
            $value = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
            if (mb_strlen($value) < 2 || mb_strlen($value) > $max) {
                $errors[$field] = $message;
            }

            return $value;
        };
        $title = $text('title', 160, 'Enter the training title.');
        $provider = $text('provider', 120, 'Enter the trainer or provider.');
        $type = $input['type'] ?? null;
        if (! is_string($type) || ! array_key_exists($type, self::TYPES)) {
            $errors['type'] = 'Choose the training type.';
        }
        $date = $input['held_on'] ?? null;
        $parsed = is_string($date) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : null;
        if ($parsed?->toDateString() !== $date || $date < '2000-01-01') {
            $errors['held_on'] = 'Enter the training date.';
        }
        $hours = trim((string) (is_scalar($input['hours'] ?? null) ? $input['hours'] : ''));
        if (preg_match('/\A\d{1,3}(\.\d{1,2})?\z/', $hours) !== 1 || (float) $hours <= 0 || (float) $hours > 200) {
            $errors['hours'] = 'Enter the hours, for example 3 or 1.5.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $cost = $input['cost'] ?? null;
        $free = is_scalar($cost) && preg_match('/\A0(\.0{1,2})?\z/', trim((string) $cost)) === 1;

        return ['title' => $title, 'type' => $type, 'provider' => $provider, 'held_on' => $date, 'hours' => $hours,
            'cost_sen' => $free ? 0 : (ClaimService::sen($cost, 'cost', true) ?? 0), 'hrd_claimable' => filter_var($input['hrd_claimable'] ?? false, FILTER_VALIDATE_BOOL)];
    }
}
