<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalItem;
use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Approvals\ListsRequests;
use App\Domain\Clinical\Dispensary\Services\DispensaryReturnService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * DSP-7: a medicine return waits for a CA Supervisor to check it once, never the person who recorded it. Same rule as the Returns to
 * check page (`DispensaryReturnService::canCheckReturns` and its waiting list): a branch source, counted only for someone who may check.
 * A row shows no reference, because a return has no document number of its own.
 */
final class DispensaryReturnSource implements ListsRequests
{
    use BuildsRequests;

    public function key(): string
    {
        return 'dispensary_return';
    }

    public function label(): string
    {
        return 'Medicine returns to check';
    }

    public function area(): string
    {
        return 'Stock';
    }

    public function kind(): string
    {
        return self::APPROVAL;
    }

    public function permissions(): array
    {
        return [DispensaryReturnService::CHECK];
    }

    public function branchScoped(): bool
    {
        return true;
    }

    public function route(): string
    {
        return 'dispensary.returns-to-check';
    }

    public function routeParameters(): array
    {
        return [];
    }

    public function hasReferences(): bool
    {
        return false;
    }

    /** The page's own waiting list (no check yet) at the branch, without returns this person recorded. */
    public static function waitingFor(User $actor, Branch $branch): Builder
    {
        return DB::table('dispensary_returns as r')->where('r.organisation_id', $actor->organisation_id)->where('r.branch_id', $branch->id)
            ->whereNotExists(fn ($w) => $w->selectRaw('1')->from('dispensary_return_checks as k')->whereColumn('k.dispensary_return_id', 'r.id'))
            ->where('r.recorded_by_user_id', '<>', $actor->id);
    }

    private function mayCheck(User $actor): bool
    {
        return $actor->can('dispensary.view.branch') && app(DispensaryReturnService::class)->canCheckReturns($actor);
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return $branch === null || ! $this->mayCheck($actor) ? 0 : self::waitingFor($actor, $branch)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = $branch === null || ! $this->mayCheck($actor) ? null : self::waitingFor($actor, $branch)->min('r.recorded_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC');
    }

    /** @return list<ApprovalItem> */
    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        return [];
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null || ! $this->mayCheck($actor)) {
            return [];
        }
        $rows = self::waitingFor($actor, $branch)->join('dispensary_items as i', 'i.id', '=', 'r.dispensary_item_id')->join('dispensary_cases as c', 'c.id', '=', 'r.dispensary_case_id')->join('visits as v', 'v.id', '=', 'c.visit_id')
            ->orderBy('r.recorded_at')->orderBy('r.id')
            ->get(['r.public_id', 'r.quantity', 'r.reason', 'r.condition', 'r.recorded_by_user_id', 'r.recorded_at', 'c.public_id as case_id', 'v.visit_number', 'i.medicine_name_snapshot', 'i.strength_snapshot', 'i.unit_snapshot']);
        $name = self::people($actor, $rows->pluck('recorded_by_user_id'));
        $reasons = ['not_used' => 'Patient did not use it', 'wrong_medicine_or_strength' => 'Wrong medicine or strength given', 'patient_reaction' => 'Patient reaction', 'dispensing_error' => 'Dispensing error'];
        $conditions = ['sealed_in_date' => 'Sealed and in date', 'opened_or_damaged' => 'Opened or damaged', 'cannot_tell' => 'Cannot tell'];

        return array_values($rows->map(function (\stdClass $r) use ($branch, $name, $reasons, $conditions): ApprovalRequest {
            $quantity = self::quantity($r->quantity, (string) $r->unit_snapshot);

            // Where the medicine goes (returns location or disposal) is chosen on the Dispensary page.
            return new ApprovalRequest('medicine-'.$r->public_id, 'Medicine return', 'Stock', trim($r->medicine_name_snapshot.' '.$r->strength_snapshot), $quantity.', visit '.$r->visit_number, $branch->name,
                self::at($r->recorded_at), $quantity, [['Returned', self::day($r->recorded_at, $branch->timezone)], ['Reason', $reasons[$r->reason] ?? 'Other'], ['Condition', $conditions[$r->condition] ?? 'Cannot tell'], ['Recorded by', $name($r->recorded_by_user_id)]],
                null, self::open('Check return', route('dispensary.show', $r->case_id, false)), null);
        })->all());
    }
}
