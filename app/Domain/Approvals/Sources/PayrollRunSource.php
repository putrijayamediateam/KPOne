<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\HR\Payroll\PayrollPermissions;
use App\Domain\HR\Payroll\Services\PayrollRunService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** A payroll run sent for approval, when this person may approve it (never one that pays their own claim). */
final class PayrollRunSource extends DecidableRowsSource
{
    public function key(): string
    {
        return 'hr_payroll';
    }

    public function label(): string
    {
        return 'Payroll to approve';
    }

    public function area(): string
    {
        return 'HR';
    }

    public function permissions(): array
    {
        return [PayrollPermissions::APPROVE];
    }

    public function branchScoped(): bool
    {
        return false;
    }

    public function route(): string
    {
        return 'hr.payroll.index';
    }

    public function __construct(private PayrollRunService $runs) {}

    protected function since(): string
    {
        return 'r.sent_at';
    }

    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        return DB::table('hr_payroll_runs as r')->where('r.organisation_id', $actor->organisation_id)->where('r.status', 'sent')->select('r.*');
    }

    protected function mayDecide(User $actor, \stdClass $row): bool
    {
        return $this->runs->deciderRefusal($actor, $row, 'approve') === null;
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        $rows = $this->decidable($actor, $branch);
        $people = DB::table('hr_payroll_run_people')->whereIn('run_id', $rows->pluck('id'))->get(['run_id', 'totals_encrypted'])->groupBy('run_id');
        $name = self::people($actor, $rows->pluck('prepared_by_user_id'));

        return array_values($rows->map(function (\stdClass $r) use ($people, $name): ApprovalRequest {
            $paid = $people->get($r->id, collect());
            $net = $paid->map(fn (\stdClass $p): ?int => self::net($p->totals_encrypted));
            $total = $net->contains(null) ? null : self::rm((int) $net->sum());
            $month = CarbonImmutable::parse((string) $r->month)->format('F Y');
            $count = self::counted($paid->count(), 'person');
            $body = ['expected_lock_version' => (int) $r->lock_version];

            return new ApprovalRequest('payroll-'.$r->public_id, 'Payroll', 'HR', $month, $r->group_name.', '.$count, null, self::at($r->sent_at), $total ?? $count,
                array_values(array_filter([['Pay group', (string) $r->group_name], ['Month', $month], ['People', (string) $paid->count()], $total === null ? null : ['Net pay', $total], ['Prepared by', $name($r->prepared_by_user_id)]])),
                ['label' => 'Payroll', 'href' => route('hr.payroll.runs.show', $r->public_id, false)],
                self::send('Approve', route('hr.payroll.runs.step', [$r->public_id, 'approve'], false), $body),
                self::send('Send back', route('hr.payroll.runs.step', [$r->public_id, 'return'], false), $body, [self::choice(PayrollRunService::RETURN_REASONS)]));
        })->all());
    }

    /** One person's net pay, or null when it cannot be read: then no total is shown rather than a wrong one. */
    private static function net(mixed $encrypted): ?int
    {
        try {
            $totals = $encrypted === null ? null : json_decode(Crypt::decryptString((string) $encrypted), true);
        } catch (DecryptException) {
            return null;
        }

        return is_array($totals) && isset($totals['net']) ? (int) $totals['net'] : null;
    }
}
