<?php

namespace App\Domain\HR\Dashboard;

use App\Domain\HR\Payroll\PayrollPermissions;
use App\Domain\HR\Payroll\Services\PayrollMoney;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * HR-9b staff cost on the HR dashboard (docs/teams/hr/HR-9-DESIGN.md section 3). Read only: it sums the totals of
 * approved or locked pay runs for one month into a single clinic-wide figure. It never returns a person, a branch or a
 * pay group, and it returns nothing at all to anyone without the prepare-payroll permission: the Director and, by the
 * owner's decision of 28 Dec 2026, the HR Manager, who already sees every pay profile.
 * To check against current law before real use (owner, 2026-11-15: no accountant). Synthetic data only.
 */
final class StaffCostService
{
    /**
     * HR-9b: one clinic-wide figure for the month, from approved or locked payroll runs only (a draft or a run waiting
     * for approval never counts). Staff cost = gross earnings (less unpaid leave) plus the employer's statutory contributions, in sen.
     * No person, branch or pay group split leaves this method; the totals are decrypted here and only summed.
     *
     * @return array<string, int|string>|null null unless the viewer holds the prepare-payroll permission
     */
    public function forMonth(User $actor, string $month): ?array
    {
        if (! $actor->can(PayrollPermissions::PREPARE)) {
            return null;
        }
        $organisationId = $actor->organisation_id;
        $first = $month.'-01';
        $runs = DB::table('hr_payroll_runs')->where('organisation_id', $organisationId)->where('month', $first)->get(['id', 'status']);
        $counted = $runs->whereIn('status', ['approved', 'locked'])->pluck('id')->all();
        $earnings = 0;
        $unpaidLeave = 0;
        $employer = 0;
        $unreadable = 0;
        $workers = [];
        $readable = [];
        if ($counted !== []) {
            $rows = DB::table('hr_payroll_run_people')->where('organisation_id', $organisationId)->whereIn('run_id', $counted)->get(['id', 'worker_id', 'totals_encrypted']);
            foreach ($rows as $row) {
                $totals = $this->totals($row->totals_encrypted);
                if ($totals === null) {
                    // An approved run should hold every person's totals: say so rather than count it as RM 0.
                    $unreadable++;

                    continue;
                }
                $earnings += (int) ($totals['earnings'] ?? 0);
                $employer += (int) ($totals['employer'] ?? 0);
                $workers[(int) $row->worker_id] = true;
                $readable[] = (int) $row->id;
            }
            // Unpaid leave sits in the deduction section, but it is pay the clinic does not spend: take it off the gross.
            // Only for people whose totals were read, so a skipped person's leave never comes off earnings never added.
            foreach (DB::table('hr_payroll_lines')->where('organisation_id', $organisationId)->whereIn('run_id', $counted)->whereIn('run_person_id', $readable)->where('kind', 'unpaid_leave')->pluck('amount_encrypted') as $encrypted) {
                $plain = $this->decrypt($encrypted);
                if ($plain === null || preg_match('/\A-?[0-9]{1,10}\z/', $plain) !== 1) {
                    $unreadable++;

                    continue;
                }
                $unpaidLeave += (int) $plain;
            }
        }
        $gross = $earnings - $unpaidLeave;

        return [
            'runs' => count($counted),
            'waiting' => $runs->count() - count($counted),
            'people' => count($workers),
            'unreadable' => $unreadable,
            'earnings' => $gross,
            'employer' => $employer,
            'total' => $gross + $employer,
            'earningsText' => PayrollMoney::rm($gross),
            'employerText' => PayrollMoney::rm($employer),
            'totalText' => PayrollMoney::rm($gross + $employer),
        ];
    }

    /** @return array<string, mixed>|null */
    private function totals(mixed $encrypted): ?array
    {
        $plain = is_string($encrypted) ? $this->decrypt($encrypted) : null;
        $totals = $plain === null ? null : json_decode($plain, true);

        return is_array($totals) ? $totals : null;
    }

    private function decrypt(string $encrypted): ?string
    {
        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }
    }
}
