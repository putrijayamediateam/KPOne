<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalItem;
use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Approvals\ListsRequests;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Models\CashClosing;
use App\Domain\Visit\Billing\Services\CashClosingService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A daily cash count waits for a second person to approve or return it (never the counter). Only the newest count of a
 * business date without a decision waits. The row shows the business date.
 */
final class CashCloseSource implements ListsRequests
{
    use BuildsRequests;

    public function key(): string
    {
        return 'cash_close';
    }

    public function label(): string
    {
        return 'Daily cash close';
    }

    public function area(): string
    {
        return 'Money';
    }

    public function kind(): string
    {
        return self::APPROVAL;
    }

    public function permissions(): array
    {
        return [CashClosingService::APPROVE_PERMISSION];
    }

    public function branchScoped(): bool
    {
        return true;
    }

    public function route(): string
    {
        return 'cash-closings.index';
    }

    public function routeParameters(): array
    {
        return [];
    }

    public function hasReferences(): bool
    {
        return true;
    }

    /** The page's own "waiting" status (the newest count of the day has no decision) without counts this person made. */
    /** @return Builder<CashClosing> */
    public static function waitingFor(User $actor, Branch $branch): Builder
    {
        return CashClosing::query()->where('cash_closings.organisation_id', $actor->organisation_id)->where('cash_closings.branch_id', $branch->id)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('cash_closing_decisions as d')->whereColumn('d.cash_closing_id', 'cash_closings.id'))
            ->whereRaw('cash_closings.revision = (select max(x.revision) from cash_closings as x where x.branch_id = cash_closings.branch_id and x.business_date = cash_closings.business_date)')
            ->where('cash_closings.counted_by_user_id', '<>', $actor->id);
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return $branch === null ? 0 : self::waitingFor($actor, $branch)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = $branch === null ? null : self::waitingFor($actor, $branch)->min('cash_closings.counted_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC');
    }

    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        if ($branch === null) {
            return [];
        }

        $items = [];
        foreach (self::waitingFor($actor, $branch)->orderBy('cash_closings.counted_at')->orderBy('cash_closings.id')->limit($limit)->get() as $closing) {
            $items[] = new ApprovalItem(
                $closing->business_date->format('j M Y'),
                CarbonImmutable::parse($closing->counted_at, 'UTC'),
                route($this->route(), ['date' => $closing->business_date->toDateString()], absolute: false),
            );
        }

        return $items;
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = self::waitingFor($actor, $branch)->orderBy('cash_closings.counted_at')->orderBy('cash_closings.id')->get();
        $name = self::people($actor, $rows->pluck('counted_by_user_id'));
        $today = CarbonImmutable::now($branch->timezone)->toDateString();
        $requests = [];
        foreach ($rows as $row) {
            $day = $row->business_date->format('j M Y');
            $gap = (int) $row->variance_sen;
            $difference = $gap === 0 ? 'No difference' : self::rm(abs($gap)).($gap < 0 ? ' short' : ' over');
            $href = route('cash-closings.index', ['date' => $row->business_date->toDateString()], false);
            // A day is approved only after it ends (branch time); until then its page says so.
            $ended = $row->business_date->toDateString() < $today;
            $body = ['expected_branch_id' => $branch->id];
            $requests[] = new ApprovalRequest('cash-'.$row->public_id, 'Cash closing', 'Money', 'Cash of '.$day, 'Counted '.self::rm((int) $row->counted_cash_sen), $branch->name,
                self::at($row->counted_at), $difference, array_values(array_filter([
                    ['Expected', self::rm((int) $row->expected_cash_sen)], ['Counted', self::rm((int) $row->counted_cash_sen)], ['Counted by', $name($row->counted_by_user_id)],
                    $gap === 0 ? null : ['Reason', (string) (CashClosingService::REASONS[$row->variance_reason_code] ?? $row->variance_reason ?? 'None given')],
                    $row->note ? ['Note', (string) $row->note] : null,
                ])), ['label' => 'Daily cash closing', 'href' => $href],
                $ended ? self::send('Approve', route('cash-closings.decide', [$row->public_id, 'approved'], false), $body) : null,
                self::send('Send back', route('cash-closings.decide', [$row->public_id, 'returned'], false), $body, [self::text('Reason')]),
                array_values(array_filter([$gap === 0 ? null : $difference, $ended ? null : 'Can be approved from tomorrow'])));
        }

        return $requests;
    }
}
