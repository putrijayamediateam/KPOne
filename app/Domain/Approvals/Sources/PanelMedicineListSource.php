<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineListService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A Panel's monthly medicine list waits for someone who did not prepare it. */
final class PanelMedicineListSource extends WaitingRowsSource
{
    public function key(): string
    {
        return 'panel_medicine_list';
    }

    public function label(): string
    {
        return 'Panel medicine lists to approve';
    }

    public function area(): string
    {
        return 'Money';
    }

    public function permissions(): array
    {
        return [PanelMedicineListService::APPROVE];
    }

    public function branchScoped(): bool
    {
        return false;
    }

    public function route(): string
    {
        return 'panel-medicine-lists.index';
    }

    protected function since(): string
    {
        return 'p.submitted_at';
    }

    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        return DB::table('panel_medicine_lists as p')->where('p.organisation_id', $actor->organisation_id)->where('p.status', 'waiting')
            ->where('p.created_by_user_id', '<>', $actor->id)->where('p.submitted_by_user_id', '<>', $actor->id)
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('panel_medicine_list_sheets as s')->whereColumn('s.panel_medicine_list_id', 'p.id')->where('s.uploaded_by_user_id', $actor->id));
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = $this->waiting($actor, $branch)->join('panels as n', 'n.id', '=', 'p.panel_id')->orderBy('p.submitted_at')->orderBy('p.id')
            ->select(['p.public_id', 'p.list_month', 'p.submitted_by_user_id', 'p.submitted_at', 'p.lock_version', 'n.name as panel'])
            ->selectSub(DB::table('panel_medicine_rules as r')->whereColumn('r.panel_medicine_list_id', 'p.id')->selectRaw('count(*)'), 'medicines')->get();
        $name = self::people($actor, $rows->pluck('submitted_by_user_id'));

        return array_values($rows->map(function (\stdClass $r) use ($branch, $name): ApprovalRequest {
            $month = CarbonImmutable::parse((string) $r->list_month)->format('F Y');
            $medicines = self::counted((int) $r->medicines, 'medicine');
            $body = ['expected_branch_id' => $branch->id, 'lock_version' => (int) $r->lock_version];

            return new ApprovalRequest('list-'.$r->public_id, 'Panel list', 'Money', $r->panel.', '.$month, $medicines, null, self::at($r->submitted_at), $medicines,
                [['Panel', (string) $r->panel], ['Month', $month], ['Medicines', number_format((int) $r->medicines)], ['Uploaded by', $name($r->submitted_by_user_id)]],
                ['label' => 'Panel medicine lists', 'href' => route('panel-medicine-lists.show', $r->public_id, false)],
                self::send('Approve', route('panel-medicine-lists.approve', $r->public_id, false), $body, [['name' => 'effective_from', 'label' => 'Applies from', 'type' => 'date', 'required' => true]], null),
                self::send('Reject', route('panel-medicine-lists.reject', $r->public_id, false), $body, [self::text('Reason', 'note', 500)], null));
        })->all());
    }
}
