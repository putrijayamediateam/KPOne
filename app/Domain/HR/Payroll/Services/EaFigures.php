<?php

namespace App\Domain\HR\Payroll\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * The EA form figures of one year (C.P.8A, LHDN guidance note EA/EC 2025), whole sen, worked out from locked payroll runs
 * by the run's month. Staff claim refunds are money given back, not income. The PERKESO line holds SOCSO and EIS.
 *
 * @phpstan-type Figures array{salary:int, bonus:int, allowance:int, benefits:int, mtd:int, cp38:int, zakat:int, epf:int, socso:int, exempt:int}
 */
final class EaFigures
{
    /** Every amount on the form, and what a person may type for the months or items KPJaya does not hold. */
    public const KEYS = ['salary', 'bonus', 'allowance', 'benefits', 'mtd', 'cp38', 'zakat', 'epf', 'socso', 'exempt'];

    /**
     * Each person in a locked run of the year.
     *
     * @param  list<int>|null  $workerIds
     * @return array<int, array{figures: Figures, months: list<int>, otherDeductions: int}>
     */
    public function year(int $organisationId, int $year, ?array $workerIds = null): array
    {
        $people = DB::table('hr_payroll_run_people as p')->join('hr_payroll_runs as r', 'r.id', '=', 'p.run_id')->where('p.organisation_id', $organisationId)
            ->where('r.status', 'locked')->whereBetween('r.month', ["{$year}-01-01", "{$year}-12-31"])
            ->when($workerIds !== null, fn ($q) => $q->whereIn('p.worker_id', $workerIds ?? []))->get(['p.id', 'p.worker_id', 'r.month', 'r.kind']);
        $manual = DB::table('hr_payroll_manual_lines')->where('organisation_id', $organisationId)->whereIn('worker_id', $people->pluck('worker_id')->unique()->all())->pluck('reason_code', 'id');
        $allowances = DB::table('hr_pay_profile_items')->where('organisation_id', $organisationId)->distinct()->pluck('item_type_id')->flip();
        $lines = DB::table('hr_payroll_lines')->where('organisation_id', $organisationId)->whereIn('run_person_id', $people->pluck('id')->all())
            ->whereIn('section', ['earnings', 'deduction', 'employee', 'mtd'])->get(['run_person_id', 'kind', 'section', 'scheme', 'item_type_id', 'source_kind', 'source_id', 'amount_encrypted'])->groupBy('run_person_id');
        $out = [];
        foreach ($people as $p) {
            $row = $out[(int) $p->worker_id] ?? ['figures' => array_fill_keys(self::KEYS, 0), 'months' => [], 'otherDeductions' => 0];
            if ($p->kind === 'regular') {
                $row['months'][] = CarbonImmutable::parse((string) $p->month)->month;
            }
            foreach ($lines->get($p->id, collect()) as $l) {
                $sen = $this->sen((string) $l->amount_encrypted);
                $reason = $l->kind === 'manual' && $l->source_kind === 'manual' ? $manual->get($l->source_id) : null;
                match (true) {
                    $l->section === 'mtd' => $row['figures']['mtd'] += $sen,
                    $l->section === 'employee' => $row['figures'][$l->scheme === 'epf' ? 'epf' : 'socso'] += $sen,
                    // Pay that was not earned comes off the salary; a recovery (a loan, an advance) does not lower the income.
                    $l->section === 'deduction' => $l->kind === 'manual' && $reason !== 'correction' ? $row['otherDeductions'] += $sen : $row['figures']['salary'] -= $sen,
                    $reason === 'bonus' => $row['figures']['bonus'] += $sen,
                    $l->kind === 'allowance' || ($l->kind === 'manual' && $allowances->has($l->item_type_id)) => $row['figures']['allowance'] += $sen,
                    default => $row['figures']['salary'] += $sen,
                };
            }
            $out[(int) $p->worker_id] = $row;
        }
        foreach ($out as &$row) {
            sort($row['months']);
        }

        return $out;
    }

    /**
     * @param  Figures  $figures
     */
    public static function income(array $figures): int
    {
        return $figures['salary'] + $figures['bonus'] + $figures['allowance'] + $figures['benefits'];
    }

    /** An unreadable amount stops the form: a wrong yearly total must never be handed to a person. */
    private function sen(string $encrypted): int
    {
        try {
            $plain = Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            abort(409, 'A payroll amount could not be read. Ask the IT owner.');
        }
        abort_unless(preg_match('/\A-?[0-9]{1,12}\z/', $plain) === 1, 409, 'A payroll amount could not be read. Ask the IT owner.');

        return (int) $plain;
    }
}
