<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\HR\Records\RecordPermissions;
use App\Domain\HR\Records\Services\BankDetailService;
use App\Domain\HR\Records\Services\RecordSupport;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** New bank details wait for someone else who may manage the staff file. */
final class BankDetailsSource extends DecidableRowsSource
{
    public function key(): string
    {
        return 'hr_bank_details';
    }

    public function label(): string
    {
        return 'Bank details to confirm';
    }

    public function area(): string
    {
        return 'HR';
    }

    public function permissions(): array
    {
        return [RecordPermissions::MANAGE];
    }

    public function branchScoped(): bool
    {
        return false;
    }

    public function route(): string
    {
        return 'hr.records.index';
    }

    public function __construct(private RecordSupport $records) {}

    protected function since(): string
    {
        return 'b.created_at';
    }

    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        return DB::table('hr_bank_details as b')->join('hr_workers as w', 'w.id', '=', 'b.worker_id')->leftJoin('users as u', 'u.id', '=', 'w.user_id')
            ->where('b.organisation_id', $actor->organisation_id)->where('b.status', 'waiting')->where('b.entered_by_user_id', '<>', $actor->id)
            ->select(['b.public_id', 'b.account_last4', 'b.entered_by_user_id', 'b.created_at', 'b.lock_version', 'w.public_id as worker_id', 'w.user_id', 'w.display_name', 'u.name as staff_name'])
            ->selectSub(DB::table('hr_bank_details as c')->whereColumn('c.worker_id', 'b.worker_id')->where('c.status', 'confirmed')->orderByDesc('c.id')->limit(1)->select('c.account_last4'), 'current_last4');
    }

    protected function mayDecide(User $actor, \stdClass $row): bool
    {
        return $this->records->refusal($actor, $row->user_id === null ? null : (int) $row->user_id) === null;
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        $rows = $this->decidable($actor, $branch);
        $name = self::people($actor, $rows->pluck('entered_by_user_id'));

        return array_values($rows->map(fn (\stdClass $r): ApprovalRequest => new ApprovalRequest('bank-'.$r->public_id, 'Bank details', 'HR', (string) ($r->staff_name ?? $r->display_name ?? 'Staff member'),
            'New account ending '.$r->account_last4, null, self::at($r->created_at), 'Account ending '.$r->account_last4,
            [['New account', 'Ending '.$r->account_last4], ['Account now', $r->current_last4 === null ? 'None' : 'Ending '.$r->current_last4], ['Entered by', $name($r->entered_by_user_id)]], null,
            // The full number must be looked at (and that look recorded) before it is confirmed, so this opens the staff file.
            self::open('Check account', route('hr.records.show', ['worker' => $r->worker_id, 'tab' => 'bank'], false)),
            self::send('Reject', route('hr.records.bank.decide', [$r->worker_id, $r->public_id, 'reject'], false), ['expected_lock_version' => (int) $r->lock_version], [self::choice(BankDetailService::REJECT_REASONS)])))->all());
    }
}
