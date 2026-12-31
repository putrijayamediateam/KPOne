<?php

namespace App\Domain\HR\Payroll\Services;

use App\Domain\HR\Payroll\PayProfileMtd;
use App\Domain\HR\Payroll\PayrollPermissions;
use App\Domain\HR\Records\Models\EmploymentPeriod;
use App\Domain\HR\Records\Models\Worker;
use App\Domain\HR\Records\Services\RecordSupport;
use App\Domain\HR\Roster\Services\RosterRules;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * EA forms (owner, 28 Dec 2026): one yearly pay statement per person, from the locked payroll runs plus the months paid
 * before KPJaya. A preparer types those, an approver checks and issues; the HR Manager may do both, never on their own
 * form. Issuing freezes an encrypted snapshot; a later change is a new version. Nothing is sent to LHDN. No new permission:
 * the payroll ones apply, and each person opens their own issued form with the payslip permission.
 *
 * @phpstan-import-type Figures from EaFigures
 */
final class EaFormService
{
    public function __construct(private RecordSupport $support, private EaFigures $figures, private PayslipService $payslips) {}

    /** @return array<string, mixed> */
    public function page(User $actor, ?int $year): array
    {
        if (! $actor->can(PayrollPermissions::PREPARE)) {
            throw new AuthorizationException('You may not see EA forms.');
        }
        $org = (int) $actor->organisation_id;
        $years = DB::table('hr_payroll_runs')->where('organisation_id', $org)->where('status', 'locked')->selectRaw('distinct extract(year from month)::int as y')->orderByDesc('y')->pluck('y')->map(fn ($y): int => (int) $y)->all();
        $today = CarbonImmutable::now($this->payslips->zone($org));
        // Forms are made for the year that has just closed: this year only once its December payroll is locked.
        $closed = DB::table('hr_payroll_runs')->where('organisation_id', $org)->where('status', 'locked')->where('kind', 'regular')->whereRaw('extract(month from month) = 12')->max('month');
        $default = $closed !== null ? CarbonImmutable::parse((string) $closed)->year : $today->year;
        $year = $year !== null && in_array($year, $years, true) ? $year : $default;
        $rows = $this->rows($actor, $year);
        $words = ['earlier' => 0, 'december' => 0, 'check' => 0, 'checked' => 0, 'issued' => 0, 'changed' => 0];
        foreach ($rows as $row) {
            $words[$row['status']]++;
        }

        return ['year' => $year, 'years' => $years === [] ? [$year] : $years, 'people' => array_values($rows), 'counts' => $words,
            'canDecide' => $actor->can(PayrollPermissions::APPROVE), 'dueBy' => 'end of February '.($year + 1)];
    }

    /** @param array<string, mixed> $input */
    public function type(User $actor, string $workerId, int $year, array $input): void
    {
        $typed = [];
        foreach (EaFigures::KEYS as $key) {
            // The main amounts are typed even when they are 0; the rest may stay empty.
            $typed[$key] = PayrollMoney::sen($input[$key] ?? null, $key, in_array($key, ['bonus', 'benefits', 'cp38', 'zakat', 'exempt'], true), true) ?? 0;
        }
        $this->write($actor, PayrollPermissions::PREPARE, $workerId, $year, 'ea_type', $input, $typed, function (User $locked, Worker $worker, ?\stdClass $form) use ($year, $typed): void {
            if ($form !== null && $form->issued_at !== null) {
                throw $this->refuse('This form is issued. Make a new version to change it.');
            }
            $this->row($locked, $worker, $year); // only someone paid through KPJaya in that year
            $values = ['typed_encrypted' => Crypt::encryptString(json_encode($typed, JSON_THROW_ON_ERROR)), 'entered_by_user_id' => $locked->id, 'entered_at' => now()->utc(),
                'decided_by_user_id' => null, 'decided_at' => null, 'checked_hash' => null];
            $this->save($locked, $worker, $year, $form, $values);
            $this->support->audit->record('hr.ea_forms.amounts_entered', null, ['worker_id' => $worker->id, 'year' => $year], $locked, null, $locked->organisation_id);
        });
    }

    /** @param array<string, mixed> $input */
    public function check(User $actor, string $workerId, int $year, array $input): void
    {
        $seen = (string) ($input['figures_hash'] ?? '');
        $this->write($actor, PayrollPermissions::APPROVE, $workerId, $year, 'ea_check', $input, [$seen], function (User $locked, Worker $worker, ?\stdClass $form) use ($year, $seen): void {
            $row = $this->row($locked, $worker, $year);
            if ($row['status'] !== 'check') {
                throw $this->refuse('This form is not ready to check.');
            }
            if ($row['checkRefusal'] !== null) {
                throw $this->refuse($row['checkRefusal']);
            }
            if (! hash_equals($row['hash'], $seen)) {
                throw $this->refuse('The figures changed. Look at them again.');
            }
            $this->save($locked, $worker, $year, $form, ['decided_by_user_id' => $locked->id, 'decided_at' => now()->utc(), 'checked_hash' => $row['hash']]);
            $this->support->audit->record('hr.ea_forms.checked', null, ['worker_id' => $worker->id, 'year' => $year], $locked, null, $locked->organisation_id);
        });
    }

    /** @param array<string, mixed> $input */
    public function issue(User $actor, string $workerId, int $year, array $input): void
    {
        $this->write($actor, PayrollPermissions::APPROVE, $workerId, $year, 'ea_issue', $input, [], fn (User $locked, Worker $worker, ?\stdClass $form) => $this->issueOne($locked, $worker, $year, $form));
    }

    /**
     * Issues every checked form of the year in one transaction, or none.
     *
     * @param  array<string, mixed>  $input
     */
    public function issueAll(User $actor, int $year, array $input): int
    {
        $key = $this->support->key($input['idempotency_key'] ?? null);
        $expected = filter_var($input['expected_count'] ?? null, FILTER_VALIDATE_INT);

        return DB::transaction(function () use ($actor, $year, $key, $expected): int {
            $actor = $this->support->lock($actor, PayrollPermissions::APPROVE);
            $hash = $this->support->hash([$year, $expected]);
            if (($done = $this->support->replay($actor, $key, 'ea_issue_all', $hash)) !== null) {
                return (int) $done;
            }
            $ids = array_keys(array_filter($this->rows($actor, $year), fn (array $r): bool => $r['status'] === 'checked' && $r['selfRefusal'] === null));
            if ($ids === [] || count($ids) !== $expected) {
                throw $this->refuse('The list changed. Look at it again.');
            }
            foreach (Worker::query()->with(['user.roles', 'personal', 'periods'])->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $worker) {
                $this->issueOne($actor, $worker, $year, $this->latest([$worker->id], $year, true)->get($worker->id));
            }
            $this->support->remember($actor, $key, 'ea_issue_all', $hash, (string) count($ids));

            return count($ids);
        });
    }

    /**
     * An issued form is never changed: this starts a new version that keeps what was typed.
     *
     * @param  array<string, mixed>  $input
     */
    public function newVersion(User $actor, string $workerId, int $year, array $input): void
    {
        $this->write($actor, PayrollPermissions::PREPARE, $workerId, $year, 'ea_version', $input, [], function (User $locked, Worker $worker, ?\stdClass $form) use ($year): void {
            if ($form === null || $form->issued_at === null) {
                throw $this->refuse('Only an issued form gets a new version.');
            }
            $this->insert($locked, $worker, $year, (int) $form->version + 1, ['typed_encrypted' => $form->typed_encrypted, 'entered_by_user_id' => $form->typed_encrypted === null ? null : $locked->id,
                'entered_at' => $form->typed_encrypted === null ? null : now()->utc()]);
            $this->support->audit->record('hr.ea_forms.version_started', null, ['worker_id' => $worker->id, 'year' => $year, 'version' => (int) $form->version + 1], $locked, null, $locked->organisation_id);
        });
    }

    /** @return list<array{id: string, year: int, issuedOn: string}> the newest issued form of each year, with no amount */
    public function mine(User $actor): array
    {
        if (! $actor->can(PayrollPermissions::PAYSLIPS_OWN)) {
            return [];
        }
        $zone = $this->payslips->zone((int) $actor->organisation_id);

        return array_values(DB::table('hr_ea_forms')->where('organisation_id', $actor->organisation_id)->where('user_id', $actor->id)->whereNotNull('issued_at')
            ->orderByDesc('year')->orderByDesc('version')->get(['public_id', 'year', 'issued_at'])->unique('year')
            ->map(fn (\stdClass $f): array => ['id' => (string) $f->public_id, 'year' => (int) $f->year, 'issuedOn' => CarbonImmutable::parse((string) $f->issued_at)->setTimezone($zone)->format('j M Y')])->all());
    }

    /**
     * One issued form to read or print: your own, or any for a payroll preparer. The open is recorded, with no amount.
     *
     * @return array<string, mixed>
     */
    public function open(User $actor, string $formId): array
    {
        return DB::transaction(function () use ($actor, $formId): array {
            $form = DB::table('hr_ea_forms')->where('organisation_id', $actor->organisation_id)->where('public_id', $formId)->whereNotNull('issued_at')->first();
            abort_if(! $form instanceof \stdClass, 404);
            $own = (int) $form->user_id === $actor->id && $actor->can(PayrollPermissions::PAYSLIPS_OWN);
            if (! $own && ! $actor->can(PayrollPermissions::PREPARE)) {
                throw new AuthorizationException('You may not open this EA form.');
            }
            $this->support->audit->record('hr.ea_forms.opened', null, ['ea_form_id' => (int) $form->id, 'own' => $own], $actor, null, $actor->organisation_id);
            $json = $this->decrypt((string) $form->snapshot_encrypted);
            abort_if(! hash_equals((string) $form->snapshot_hash, hash('sha256', $json)), 409);

            return ['id' => (string) $form->public_id, 'own' => $own, ...(array) json_decode($json, true, 16, JSON_THROW_ON_ERROR)];
        });
    }

    private function issueOne(User $actor, Worker $worker, int $year, ?\stdClass $form): void
    {
        $row = $this->row($actor, $worker, $year);
        if ($form === null || $row['status'] !== 'checked') {
            throw $this->refuse('Check this form before you issue it.');
        }
        if ($row['selfRefusal'] !== null) {
            throw $this->refuse($row['selfRefusal']);
        }
        $now = now()->utc();
        $json = json_encode(['format' => 1, 'year' => $year, 'version' => (int) $form->version, ...$this->particulars($worker, $year), 'figures' => $row['figures'], 'income' => $row['income'],
            'letterhead' => $this->payslips->letterhead($worker, CarbonImmutable::create($year, 12, 1) ?? $now->toImmutable()),
            'officer' => ['name' => $actor->name, 'designation' => self::roleLabel($actor)],
            'issuedOn' => $now->toImmutable()->setTimezone($this->payslips->zone((int) $actor->organisation_id))->format('j M Y')], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->save($actor, $worker, $year, $form, ['issued_by_user_id' => $actor->id, 'issued_at' => $now, 'snapshot_encrypted' => Crypt::encryptString($json), 'snapshot_hash' => hash('sha256', $json)]);
        $this->support->audit->record('hr.ea_forms.issued', null, ['worker_id' => $worker->id, 'year' => $year, 'version' => (int) $form->version], $actor, null, $actor->organisation_id);
    }

    /** @return array<string, mixed> */
    private function row(User $actor, Worker $worker, int $year): array
    {
        return $this->rows($actor, $year, [$worker->id])[$worker->id] ?? throw $this->refuse('This person has no locked payroll in '.$year.'.');
    }

    /**
     * @param  list<int>|null  $workerIds
     * @return array<int, array<string, mixed>> by worker id, in name order
     */
    private function rows(User $actor, int $year, ?array $workerIds = null): array
    {
        $paid = $this->figures->year((int) $actor->organisation_id, $year, $workerIds);
        $forms = $this->latest(array_keys($paid), $year);
        $names = User::query()->whereIn('id', $forms->flatMap(fn (\stdClass $f): array => [$f->entered_by_user_id, $f->decided_by_user_id])->filter()->unique()->all())->pluck('name', 'id');
        $zone = $this->payslips->zone((int) $actor->organisation_id);
        $rows = [];
        foreach (Worker::query()->with(['user.roles', 'personal', 'periods'])->whereIn('id', array_keys($paid))->get()->sortBy(fn (Worker $w): string => mb_strtolower($w->name())) as $w) {
            $form = $forms->get($w->id);
            $typed = $form?->typed_encrypted === null ? null : $this->typed((string) $form->typed_encrypted);
            $figures = [];
            foreach (EaFigures::KEYS as $key) {
                $figures[$key] = $paid[$w->id]['figures'][$key] + ($typed[$key] ?? 0);
            }
            $months = $this->months($w, $year);
            $last = max([0, ...$paid[$w->id]['months']]);
            $later = array_values(array_filter($months, fn (int $m): bool => $m > $last));
            $missing = array_values(array_filter($months, fn (int $m): bool => $m < $last && ! in_array($m, $paid[$w->id]['months'], true)));
            $hash = $this->support->hash([$w->id, $year, $figures]);
            $selfRefusal = $w->user_id === $actor->id ? 'Someone else checks and issues your own EA form.' : null;
            $checkRefusal = $selfRefusal ?? ($form?->entered_by_user_id === $actor->id && ! $actor->hasRole('hr_manager') ? 'You typed the amounts, so someone else checks this form.' : null);
            // An issued form whose figures moved (an adjustment run locked later) needs a new version.
            $status = match (true) {
                $form?->issued_at !== null => hash_equals((string) $form->checked_hash, $hash) ? 'issued' : 'changed',
                $later !== [] => 'december',
                $missing !== [] && $typed === null => 'earlier',
                $form?->checked_hash !== null && hash_equals((string) $form->checked_hash, $hash) => 'checked',
                default => 'check',
            };
            $rows[$w->id] = ['id' => $w->public_id, 'name' => $w->name(), 'role' => self::roleLabel($w->user), 'status' => $status, 'figures' => $figures, 'income' => EaFigures::income($figures), 'hash' => $hash,
                'typed' => $typed, 'typedBy' => $form?->entered_by_user_id === null ? null : $names->get($form->entered_by_user_id), 'checkedBy' => $form?->decided_by_user_id === null ? null : $names->get($form->decided_by_user_id),
                'issuedOn' => $form?->issued_at === null ? null : CarbonImmutable::parse((string) $form->issued_at)->setTimezone($zone)->format('j M Y'), 'formId' => $form?->issued_at === null ? null : (string) $form->public_id,
                'version' => (int) ($form->version ?? 1), 'lockVersion' => (int) ($form->lock_version ?? 0), 'runMonths' => self::monthWords($paid[$w->id]['months']), 'missing' => self::monthWords($missing), 'waitsFor' => self::monthWords($later),
                'otherDeductions' => $paid[$w->id]['otherDeductions'], 'noIdentity' => $w->personal?->identity_encrypted === null, 'selfRefusal' => $selfRefusal, 'checkRefusal' => $checkRefusal];
        }

        return $rows;
    }

    /** @return list<int> the months of the year the person was employed */
    private function months(Worker $worker, int $year): array
    {
        return array_values(array_filter(range(1, 12), function (int $m) use ($worker, $year): bool {
            $first = sprintf('%04d-%02d-01', $year, $m);
            $end = CarbonImmutable::parse($first)->endOfMonth()->toDateString();

            return $worker->periods->contains(fn (EmploymentPeriod $p): bool => $p->starts_on->toDateString() <= $end && ($p->ends_on === null || $p->ends_on->toDateString() >= $first));
        }));
    }

    /** @return array<string, mixed> */
    private function particulars(Worker $worker, int $year): array
    {
        $personal = $worker->personal;
        $from = $worker->periods->min(fn (EmploymentPeriod $p): string => $p->starts_on->toDateString());
        $open = $worker->periods->contains(fn (EmploymentPeriod $p): bool => $p->ends_on === null);
        $to = $open ? null : $worker->periods->max(fn (EmploymentPeriod $p): string => (string) $p->ends_on?->toDateString());
        $day = fn (?string $d): ?string => $d !== null && str_starts_with($d, (string) $year) && ! str_ends_with($d, $d === $from ? '-01-01' : '-12-31') ? CarbonImmutable::parse($d)->format('j M Y') : null;
        $identity = $personal?->identity_encrypted;

        return ['name' => $personal?->legal_name_encrypted ?: $worker->name(),
            'job' => DB::table('hr_positions')->where('worker_id', $worker->id)->where('from_date', '<=', "{$year}-12-31")->orderByDesc('from_date')->value('title') ?? self::roleLabel($worker->user),
            'ic' => $personal?->identity_kind === 'ic' ? $identity : null, 'passport' => $personal?->identity_kind === 'passport' ? $identity : null, 'from' => $day($from), 'to' => $day($to),
            'tax' => $personal?->tax_number_encrypted, 'epf' => $personal?->epf_number_encrypted, 'socso' => $personal?->socso_number_encrypted, 'children' => $this->children($worker, $year)];
    }

    /** Children for tax relief, from the pay profile the year's last MTD was worked out on; null when it was not recorded. */
    private function children(Worker $worker, int $year): ?int
    {
        $profile = DB::table('hr_pay_profiles')->where('worker_id', $worker->id)->where('status', 'confirmed')->where('effective_from', '<=', "{$year}-12-31")
            ->orderByDesc('effective_from')->orderByDesc('id')->first();
        $details = $profile instanceof \stdClass ? PayProfileMtd::read($profile) : null;

        return $details === null ? null : (int) $details['children'];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<mixed>  $parts
     * @param  \Closure(User, Worker, \stdClass|null): void  $change
     */
    private function write(User $actor, string $permission, string $workerId, int $year, string $action, array $input, array $parts, \Closure $change): void
    {
        $key = $this->support->key($input['idempotency_key'] ?? null);
        $subject = $this->support->workerUserId($actor, $workerId);
        DB::transaction(function () use ($actor, $permission, $workerId, $year, $action, $input, $parts, $change, $key, $subject): void {
            $actor = $this->support->lock($actor, $permission, [$subject]);
            $hash = $this->support->hash([$workerId, $year, $input['expected_lock_version'] ?? null, $parts]);
            if ($this->support->replay($actor, $key, $action, $hash) !== null) {
                return;
            }
            $worker = $this->support->lockWorker($actor, $workerId);
            if ($worker->user_id === null || $worker->user_id === $actor->id) {
                throw $this->refuse('Someone else does this. It is your own EA form.');
            }
            $form = $this->latest([$worker->id], $year, true)->get($worker->id);
            $this->support->assertLock($form ?? (object) ['lock_version' => 0], $input);
            $change($actor, $worker, $form);
            $this->support->remember($actor, $key, $action, $hash, 'done');
        });
    }

    /** @param array<string, mixed> $values */
    private function save(User $actor, Worker $worker, int $year, ?\stdClass $form, array $values): void
    {
        if ($form === null) {
            $this->insert($actor, $worker, $year, 1, $values);

            return;
        }
        DB::table('hr_ea_forms')->where('id', $form->id)->update([...$values, 'lock_version' => (int) $form->lock_version + 1, 'updated_at' => now()->utc()]);
    }

    /** @param array<string, mixed> $values */
    private function insert(User $actor, Worker $worker, int $year, int $version, array $values): void
    {
        DB::table('hr_ea_forms')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $actor->organisation_id, 'worker_id' => $worker->id, 'user_id' => $worker->user_id, 'year' => $year, 'version' => $version,
            ...$values, 'created_at' => now()->utc(), 'updated_at' => now()->utc()]);
    }

    /**
     * @param  list<int>  $workerIds
     * @return Collection<int, \stdClass> the newest version of each person's form
     */
    private function latest(array $workerIds, int $year, bool $lock = false): Collection
    {
        return DB::table('hr_ea_forms')->whereIn('worker_id', $workerIds)->where('year', $year)->orderBy('version')->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy(fn (\stdClass $f): int => (int) $f->worker_id);
    }

    /** @return array<string, int> */
    private function typed(string $encrypted): array
    {
        return array_map(intval(...), (array) json_decode($this->decrypt($encrypted), true, 4, JSON_THROW_ON_ERROR));
    }

    private function decrypt(string $value): string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            abort(409, 'This EA form could not be read. Ask the IT owner.');
        }
    }

    /** @param list<int> $months "January to October", or the names with commas */
    private static function monthWords(array $months): ?string
    {
        if ($months === []) {
            return null;
        }
        $name = fn (int $m): string => CarbonImmutable::create(2000, $m, 1)?->format('F') ?? '';

        return count($months) > 2 && $months === range($months[0], $months[array_key_last($months)]) ? $name($months[0]).' to '.$name($months[array_key_last($months)]) : Arr::join(array_map($name, $months), ', ', ' and ');
    }

    private static function roleLabel(?User $user): string
    {
        $roles = $user?->roles->pluck('name')->all() ?? [];
        foreach (RosterRules::ROLE_LABELS as $role => $label) {
            if (in_array($role, $roles, true)) {
                return $label;
            }
        }

        return '';
    }

    private function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['ea' => $message]);
    }
}
