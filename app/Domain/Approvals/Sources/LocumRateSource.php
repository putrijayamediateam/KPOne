<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\HR\LocumPay\LocumPayPermissions;
use App\Domain\HR\LocumPay\Services\LocumPayPageService;
use App\Domain\HR\LocumPay\Services\LocumPayStatement;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A locum's new rate waits for someone who may confirm it (never their own; what they entered only for an HR Manager). */
final class LocumRateSource extends WaitingRowsSource
{
    public function key(): string
    {
        return 'hr_locum_rate';
    }

    public function label(): string
    {
        return 'Locum rates to confirm';
    }

    public function area(): string
    {
        return 'HR';
    }

    public function permissions(): array
    {
        return [LocumPayPermissions::DECIDE_RATE];
    }

    public function branchScoped(): bool
    {
        return false;
    }

    public function route(): string
    {
        return 'hr.locum-pay.index';
    }

    protected function since(): string
    {
        return 'r.entered_at';
    }

    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        $own = LocumPayStatement::workerForUser($actor->organisation_id, $actor->id);

        return DB::table('hr_locum_pay_rates as r')->where('r.organisation_id', $actor->organisation_id)->where('r.status', 'waiting')
            ->when($own !== null, fn (Builder $q) => $q->where('r.worker_id', '<>', $own->id ?? 0))
            ->unless($actor->hasRole('hr_manager'), fn (Builder $q) => $q->where('r.entered_by_user_id', '<>', $actor->id));
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        $rows = $this->waiting($actor, $branch)->join('hr_workers as w', 'w.id', '=', 'r.worker_id')->orderBy('r.entered_at')->orderBy('r.id')
            ->select(['r.public_id', 'r.kind', 'r.amount_encrypted', 'r.effective_from', 'r.entered_by_user_id', 'r.entered_at', 'r.lock_version', 'w.display_name'])
            ->selectSub(DB::table('hr_locum_pay_rates as c')->whereColumn('c.worker_id', 'r.worker_id')->whereColumn('c.kind', 'r.kind')->where('c.status', 'confirmed')->orderByDesc('c.effective_from')->orderByDesc('c.id')->limit(1)->select('c.amount_encrypted'), 'current')->get();
        $name = self::people($actor, $rows->pluck('entered_by_user_id'));

        return array_values($rows->map(function (\stdClass $r) use ($name): ApprovalRequest {
            $per = $r->kind === 'hour' ? ' an hour' : ' a session';
            $rate = LocumPayStatement::rm((int) LocumPayStatement::decryptSen((string) $r->amount_encrypted)).$per;
            $now = $r->current === null ? null : LocumPayStatement::decryptSen((string) $r->current);
            $from = self::day($r->effective_from);
            $body = ['expected_lock_version' => (int) $r->lock_version];

            return new ApprovalRequest('rate-'.$r->public_id, 'Locum rate', 'HR', (string) $r->display_name, $rate.' from '.$from, null, self::at($r->entered_at), $rate,
                [['Rate now', $now === null ? 'None' : LocumPayStatement::rm($now).$per], ['New rate', $rate], ['From', $from], ['Entered by', $name($r->entered_by_user_id)]],
                ['label' => 'Locum pay', 'href' => $this->href()],
                self::send('Confirm', route('hr.locum-pay.rates.confirm', $r->public_id, false), $body),
                self::send('Reject', route('hr.locum-pay.rates.reject', $r->public_id, false), $body, [self::choice(LocumPayPageService::REJECT_REASONS)]));
        })->all());
    }
}
