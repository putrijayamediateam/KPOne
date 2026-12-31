<?php

namespace App\Domain\HR\Records\Services;

use App\Domain\HR\Attendance\ClockPermissions;
use App\Domain\HR\Attendance\Services\AttendanceDays;
use App\Domain\HR\Attendance\Services\AttendanceTotals;
use App\Domain\HR\Claims\ClaimPermissions;
use App\Domain\HR\Credentials\CredentialPermissions;
use App\Domain\HR\Credentials\Services\CredentialsPageService;
use App\Domain\HR\Leave\LeavePermissions;
use App\Domain\HR\Leave\Models\LeaveRequest;
use App\Domain\HR\Leave\Models\LeaveType;
use App\Domain\HR\Leave\Services\LeaveBalanceService;
use App\Domain\HR\Leave\Services\LeavePageService;
use App\Domain\HR\Leave\Services\LeaveSettingsService;
use App\Domain\HR\Letters\LetterPermissions;
use App\Domain\HR\Letters\Services\LettersPageService;
use App\Domain\HR\LocumPay\LocumPayPermissions;
use App\Domain\HR\LocumPay\Services\LocumPayStatement;
use App\Domain\HR\Payroll\PayrollPermissions;
use App\Domain\HR\Payroll\Services\PayrollSetupService;
use App\Domain\HR\Payroll\Services\PayslipService;
use App\Domain\HR\Records\Models\EmploymentPeriod;
use App\Domain\HR\Records\Models\Worker;
use App\Domain\HR\Records\RecordPermissions;
use App\Domain\HR\Roster\Models\RosterShift;
use App\Domain\HR\Roster\RosterPermissions;
use App\Domain\HR\Training\TrainingPageService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Everything about one person on their staff file (owner, HR prototype idea 21): the tiles of the blue card and the
 * Leave, Credentials, Training, Pay, Letters and Locum pay tabs. Read only. Each tile and tab needs the permission of the module it
 * reads, so the file never shows more than that module would; one that is not allowed is left out.
 */
final class StaffFileOverview
{
    /** Probation is asked about from this many days before it ends, until this many days after it ended without an answer. */
    public const PROBATION_ALERT_DAYS = 14;

    public const PROBATION_OVERDUE_DAYS = 90;

    /** A contract end this close is marked on the card. */
    public const CONTRACT_ALERT_DAYS = 60;

    private const ROWS = 30;

    public function __construct(
        private RecordSupport $support,
        private AttendanceDays $days,
        private AttendanceTotals $totals,
        private LeaveSettingsService $leaveSettings,
        private LeaveBalanceService $balances,
        private CredentialsPageService $credentials,
        private LettersPageService $letters,
        private PayslipService $payslips,
    ) {}

    /** @return list<string> the tabs this viewer gets after Checklist; none on your own file */
    public function tabs(User $actor, Worker $worker): array
    {
        if ($worker->user_id === $actor->id) {
            return [];
        }
        $locum = $worker->kind === 'locum';
        // Pay and letters of someone the viewer may not manage (a Director, for the HR Manager) stay out, as in their modules.
        $managed = $worker->user === null || $this->support->refusalFor($actor, $worker->user) === null;

        return array_keys(array_filter([
            'leave' => ! $locum && $actor->can(LeavePermissions::MANAGE),
            'credentials' => $actor->can(CredentialPermissions::MANAGE),
            'training' => $actor->can(RecordPermissions::MANAGE),
            'pay' => ! $locum && $managed && $actor->can(PayrollPermissions::PREPARE),
            'letters' => $managed && $actor->can(LetterPermissions::ISSUE),
            'locum_pay' => $locum && $actor->can(LocumPayPermissions::MANAGE),
        ]));
    }

    /** @return array<string, mixed>|null the rows of one of those tabs */
    public function tab(User $actor, Worker $worker, string $tab, CarbonImmutable $today): ?array
    {
        return match ($tab) {
            'leave' => $this->leave($worker),
            'credentials' => ['rows' => $this->credentials->forWorker($worker)],
            'training' => ['rows' => app(TrainingPageService::class)->forWorker($worker)], // resolved late: that page lists the staff files
            'pay' => $this->pay($worker, $today),
            'letters' => ['rows' => $this->letters->forWorker($actor, $worker)],
            'locum_pay' => $this->locumPay($worker, $today),
            default => null,
        };
    }

    /**
     * The contract that ends soon with nothing after it, and what a renewal starts with: the day after, one more year.
     *
     * @param  Collection<int, EmploymentPeriod>  $periods  newest first
     * @return array{typeLabel: string, endsOn: string, daysLeft: int, startsOn: string, suggestedEnd: string, types: list<array{value: string, label: string}>}|null
     */
    public function contractEnding(Worker $worker, Collection $periods, CarbonImmutable $today): ?array
    {
        // Stored days have no time zone, so the branch's day is compared as a plain day.
        $today = CarbonImmutable::parse($today->toDateString());
        $period = $periods->first(fn (EmploymentPeriod $p): bool => $p->starts_on->lessThanOrEqualTo($today));
        $ends = $period?->ends_on;
        // Someone who resigned or retired has a last day, not a contract to renew.
        if ($period === null || $ends === null || $period->end_reason !== 'contract_ended' || $ends->lessThan($today)
            || $ends->greaterThan($today->addDays(self::CONTRACT_ALERT_DAYS)) || self::continues($periods, $today)) {
            return null;
        }
        $types = $worker->kind === 'locum' ? ['locum'] : array_values(array_unique([$period->type, 'contract', 'permanent']));

        return ['typeLabel' => StaffFileService::TYPES[$period->type] ?? $period->type, 'endsOn' => $ends->toDateString(), 'daysLeft' => (int) $today->diffInDays($ends),
            'startsOn' => $ends->addDay()->toDateString(), 'suggestedEnd' => $ends->addYear()->toDateString(),
            'types' => array_map(fn (string $t): array => ['value' => $t, 'label' => StaffFileService::TYPES[$t]], $types)];
    }

    /**
     * Probation that is not confirmed yet: running, or ended with nobody saying whether the person stays.
     *
     * @return array{periodId: string, lockVersion: int, endsOn: string, daysLeft: int, soon: bool, confirmOn: string, extendTo: string}|null
     */
    public static function probation(?EmploymentPeriod $period, CarbonImmutable $today): ?array
    {
        $today = CarbonImmutable::parse($today->toDateString());
        $ends = $period?->probation_ends_on;
        if ($period === null || $ends === null || $period->confirmed_on !== null || $period->starts_on->greaterThan($today)
            || ($period->ends_on !== null && $period->ends_on->lessThan($today)) || $ends->lessThan($today->subDays(self::PROBATION_OVERDUE_DAYS))) {
            return null;
        }
        $left = (int) $today->diffInDays($ends, false);

        return ['periodId' => $period->public_id, 'lockVersion' => $period->lock_version, 'endsOn' => $ends->toDateString(), 'daysLeft' => $left,
            'soon' => $left <= self::PROBATION_ALERT_DAYS, 'confirmOn' => $ends->addDay()->toDateString(), 'extendTo' => $ends->addMonthsNoOverflow(3)->toDateString()];
    }

    /** "Probation ends in 7 days", or "Probation ended, not confirmed". */
    public static function probationWords(int $daysLeft): string
    {
        return match (true) {
            $daysLeft < 0 => 'Probation ended, not confirmed',
            $daysLeft === 0 => 'Probation ends today',
            $daysLeft === 1 => 'Probation ends tomorrow',
            default => "Probation ends in {$daysLeft} days",
        };
    }

    /** @param Collection<int, EmploymentPeriod> $periods */
    private static function continues(Collection $periods, CarbonImmutable $today): bool
    {
        return $periods->contains(fn (EmploymentPeriod $p): bool => $p->starts_on->greaterThan($today));
    }

    /**
     * @param  Collection<int, EmploymentPeriod>  $periods  newest first
     * @param  array{label: string, state: string}|null  $signIn
     * @return list<array{label: string, value: string, tone: string}> tone is plain, green, amber or red
     */
    public function tiles(User $actor, Worker $worker, Collection $periods, ?array $signIn, CarbonImmutable $today): array
    {
        $org = (int) $worker->organisation_id;
        $locum = $worker->kind === 'locum';
        $userId = $locum ? LocumPayStatement::linkedUserId((int) $worker->id) : $worker->user_id;
        $tile = fn (string $label, string $value, string $tone = 'plain'): array => ['label' => $label, 'value' => $value, 'tone' => $tone];
        $current = $periods->first(fn (EmploymentPeriod $p): bool => $p->starts_on->lessThanOrEqualTo($today)) ?? $periods->last();
        $tiles = [];
        if ($userId !== null && $actor->can(RosterPermissions::MANAGE)) {
            $tiles[] = $tile('Works today', $this->worksToday($org, $userId, $today));
        }
        if ($actor->can(CredentialPermissions::MANAGE)) {
            $tiles[] = $this->credentialTile($this->credentials->forWorker($worker), $tile);
        }
        if ($locum) {
            $first = $periods->last();
            $tiles[] = $tile('Locum since', $first === null ? 'Not recorded' : $first->starts_on->format('j M Y'));
            $tiles[] = $tile('KPJaya sign-in', ['linked' => 'Yes', 'open' => 'Asked for'][$signIn['state'] ?? ''] ?? 'No');

            return $tiles;
        }
        $ends = $current?->ends_on;
        $probation = self::probation($current, $today);
        if ($ends !== null) {
            $tiles[] = $tile('Contract ends', $ends->format('j M Y'),
                $ends->toDateString() <= $today->addDays(self::CONTRACT_ALERT_DAYS)->toDateString() && $ends->toDateString() >= $today->toDateString() && ! self::continues($periods, $today) ? 'amber' : 'plain');
        } elseif ($probation !== null) {
            $tiles[] = $tile('Probation ends', CarbonImmutable::parse($probation['endsOn'])->format('j M Y'), $probation['soon'] ? 'amber' : 'plain');
        } else {
            $tiles[] = $tile('Employed since', $current === null ? 'Not recorded' : $current->starts_on->format('j M Y'));
        }
        if ($worker->user !== null && $actor->can(LeavePermissions::MANAGE)) {
            $type = $this->leaveSettings->types($org)->first(fn (LeaveType $t): bool => $t->code === 'ANNUAL' && $t->is_active);
            if ($type !== null) {
                $annual = $this->balances->summary($worker->user, [$type], $today->year, $today)[0];
                $tiles[] = $tile('Annual leave left', "{$annual['left']} of {$annual['entitled']} days");
            }
        }
        if ($userId !== null && $actor->can(ClockPermissions::REVIEW)) {
            $late = (int) ($this->totals->summary($org, [$userId], $today->startOfMonth(), $today)[$userId]['late'] ?? 0);
            $tiles[] = $tile('Late this month', $late === 0 ? 'Never' : ($late === 1 ? '1 time' : "{$late} times"));
        }
        if ($userId !== null && ($actor->can(ClaimPermissions::APPROVE) || $actor->can(ClaimPermissions::MANAGE))) {
            $waiting = (int) DB::table('hr_staff_claims')->where('organisation_id', $org)->where('claimant_user_id', $userId)->where('status', 'waiting')->sum('amount_sen');
            $tiles[] = $tile('Claims waiting', $waiting === 0 ? 'None' : LocumPayStatement::rm($waiting));
        }

        return $tiles;
    }

    private function worksToday(int $org, int $userId, CarbonImmutable $today): string
    {
        $away = LeaveRequest::query()->where('user_id', $userId)->where('status', 'approved')->whereDate('start_date', '<=', $today->toDateString())
            ->whereDate('end_date', '>=', $today->toDateString())->exists();
        $shifts = $this->days->shifts($org, [$userId], $today, $today)->sortBy('starts_at');
        if ($shifts->isEmpty()) {
            return $away ? 'On leave' : 'Not on the roster';
        }

        return $shifts->map(function (RosterShift $s): string {
            $zone = $s->version->week->branch->timezone;

            return $s->starts_at->setTimezone($zone)->format('g:i A').' to '.$s->ends_at->setTimezone($zone)->format('g:i A');
        })->implode(', ');
    }

    /**
     * The worst credential in one line.
     *
     * @param  list<array{name: string, code: string, words: string, expiresOn: string|null, required: bool, issuedOn: string|null}>  $cards
     * @param  \Closure(string, string, string=): array{label: string, value: string, tone: string}  $tile
     * @return array{label: string, value: string, tone: string}
     */
    private function credentialTile(array $cards, \Closure $tile): array
    {
        foreach (['expired' => ['expired', 'red'], 'not_recorded' => ['missing', 'red'], 'not_done' => ['not done', 'red'], 'expiring' => ['ends ', 'amber']] as $code => [$word, $tone]) {
            foreach ($cards as $card) {
                if ($card['code'] === $code) {
                    return $tile('Credentials', $card['name'].' '.$word.($code === 'expiring' ? $this->day($card['expiresOn']) : ''), $tone);
                }
            }
        }

        return $cards === [] ? $tile('Credentials', 'None needed') : $tile('Credentials', 'All valid', 'green');
    }

    /** @return array<string, mixed> */
    private function leave(Worker $worker): array
    {
        $names = LeaveType::query()->where('organisation_id', $worker->organisation_id)->pluck('name', 'id');

        return ['rows' => array_values(LeaveRequest::query()->where('user_id', $worker->user_id)->orderByDesc('start_date')->orderByDesc('id')->limit(self::ROWS)->get()
            ->map(function (LeaveRequest $r) use ($names): array {
                $row = LeavePageService::requestRow($r, (string) ($names[$r->leave_type_id] ?? 'Leave'));

                return ['id' => $row['publicId'], 'dates' => $row['dates'], 'type' => $row['type'], 'days' => $row['days'], 'status' => $row['status'], 'statusLabel' => $row['statusLabel']];
            })->all())];
    }

    /**
     * No amount from the pay profile or a payslip: those open in Payroll, where each open is recorded.
     *
     * @return array<string, mixed>
     */
    private function pay(Worker $worker, CarbonImmutable $today): array
    {
        $outside = PayrollSetupService::isManager($worker);
        $profiles = DB::table('hr_pay_profiles')->where('worker_id', $worker->id)->whereIn('status', ['confirmed', 'waiting'])->orderByDesc('effective_from')->orderByDesc('id')
            ->get(['status', 'effective_from']);
        $current = $profiles->first(fn (\stdClass $p): bool => $p->status === 'confirmed' && substr((string) $p->effective_from, 0, 10) <= $today->toDateString());

        return [
            'outside' => $outside,
            'profile' => $outside ? 'Pay kept outside KPJaya in this version.' : ($current === null ? 'No pay profile yet' : 'In force from '.$this->day((string) $current->effective_from)),
            'changeWaiting' => $profiles->contains('status', 'waiting'),
            'payslips' => $worker->user_id === null ? [] : $this->payslips->issuedTo((int) $worker->organisation_id, $worker->user_id),
            'claims' => array_values(DB::table('hr_staff_claims as c')->leftJoin('hr_claim_category_versions as v', fn ($j) => $j->on('v.category_id', '=', 'c.category_id')->on('v.version', '=', 'c.category_version'))
                ->where('c.organisation_id', $worker->organisation_id)->where('c.claimant_user_id', $worker->user_id)->orderByDesc('c.created_at')->orderByDesc('c.id')->limit(self::ROWS)
                ->get(['c.public_id', 'c.number', 'c.spent_on', 'c.amount_sen', 'c.status', 'v.name'])
                ->map(fn (\stdClass $c): array => ['id' => (string) $c->public_id, 'number' => (string) $c->number, 'category' => (string) ($c->name ?? 'Claim'), 'spentOn' => $this->day((string) $c->spent_on),
                    'amount' => LocumPayStatement::rm((int) $c->amount_sen), 'status' => (string) $c->status])->all()),
        ];
    }

    /** @return array<string, mixed> this month's locum pay */
    private function locumPay(Worker $worker, CarbonImmutable $today): array
    {
        $month = $today->format('Y-m');
        $statement = LocumPayStatement::build((int) $worker->organisation_id, (int) $worker->id, $month.'-01');
        $rate = LocumPayStatement::rateOn(LocumPayStatement::confirmedRates((int) $worker->id), $today->toDateString());

        return [
            'month' => $month,
            'monthLabel' => $today->format('F Y'),
            'rate' => $rate === null || $rate['sen'] === null ? null : LocumPayStatement::rm($rate['sen']).($rate['kind'] === 'hour' ? ' an hour' : ' a session'),
            'total' => $rate === null && ! $statement['paid'] ? null : LocumPayStatement::rm((int) $statement['total']),
            'shifts' => count($statement['lines']),
            'paid' => $statement['paid'],
        ];
    }

    private function day(?string $date): string
    {
        return $date === null ? '' : CarbonImmutable::parse(substr($date, 0, 10))->format('j M Y');
    }
}
