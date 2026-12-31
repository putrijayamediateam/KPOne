<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalItem;
use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Approvals\ListsRequests;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A purchase request waits for a reviewer at the branch to convert or reject it (never the requester). Shows the request number. */
final class PurchaseRequestSource implements ListsRequests
{
    use BuildsRequests;

    public function key(): string
    {
        return 'purchase_request';
    }

    public function label(): string
    {
        return 'Purchase requests to review';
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
        return [ProcurementService::CREATE_PERMISSION];
    }

    public function branchScoped(): bool
    {
        return true;
    }

    public function route(): string
    {
        return 'inventory.purchase-requests';
    }

    public function routeParameters(): array
    {
        return ['tab' => 'waiting'];
    }

    public function hasReferences(): bool
    {
        return true;
    }

    /** The page's own "waiting" tab at the branch, without requests this person sent (`refuseRequester`). */
    public static function waitingFor(User $actor, Branch $branch): Builder
    {
        return DB::table('inventory_purchase_requests as r')->where('r.organisation_id', $actor->organisation_id)
            ->where('r.branch_id', $branch->id)->where('r.status', 'waiting')->where('r.requested_by_user_id', '<>', $actor->id);
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return $branch === null ? 0 : self::waitingFor($actor, $branch)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = $branch === null ? null : self::waitingFor($actor, $branch)->min('r.requested_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC');
    }

    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        if ($branch === null) {
            return [];
        }
        $href = route($this->route(), $this->routeParameters(), absolute: false);

        return array_values(self::waitingFor($actor, $branch)->orderBy('r.requested_at')->orderBy('r.id')->limit($limit)->get(['r.request_number', 'r.requested_at'])
            ->map(fn (object $row): ApprovalItem => new ApprovalItem((string) $row->request_number, CarbonImmutable::parse((string) $row->requested_at, 'UTC'), $href))->all());
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = self::waitingFor($actor, $branch)->join('inventory_locations as l', 'l.id', '=', 'r.destination_location_id')->leftJoin('inventory_suppliers as s', 's.id', '=', 'r.preferred_supplier_id')
            ->orderBy('r.requested_at')->orderBy('r.id')->get(['r.id', 'r.public_id', 'r.request_number', 'r.requested_by_user_id', 'r.requested_at', 'r.lock_version', 'l.name as location', 's.name as supplier']);
        $lines = DB::table('inventory_purchase_request_lines as x')->join('inventory_skus as k', 'k.id', '=', 'x.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 'k.inventory_item_id')
            ->whereIn('x.purchase_request_id', $rows->pluck('id'))->orderBy('x.id')->get(['x.purchase_request_id', 'x.requested_quantity', 'k.stock_unit', self::itemName()])->groupBy('purchase_request_id');
        $name = self::people($actor, $rows->pluck('requested_by_user_id'));

        return array_values($rows->map(function (\stdClass $r) use ($branch, $lines, $name): ApprovalRequest {
            $items = $lines->get($r->id, collect());
            $count = self::counted($items->count(), 'item');

            return new ApprovalRequest('request-'.$r->public_id, 'Purchase request', 'Stock', (string) $r->request_number, $count, $branch->name, self::at($r->requested_at), $count,
                array_values(array_filter([
                    ...$items->map(fn (\stdClass $i): array => [(string) $i->item, self::quantity($i->requested_quantity, (string) $i->stock_unit)])->all(),
                    ['Deliver to', (string) $r->location], $r->supplier === null ? null : ['Supplier', (string) $r->supplier], ['Asked by', $name($r->requested_by_user_id)],
                ])), null, self::open('Create order', $this->href()),
                self::send('Reject', route('inventory.purchase-requests.act', [$r->public_id, 'reject'], false), ['expected_branch_id' => $branch->id, 'lock_version' => (int) $r->lock_version],
                    [self::choice(['not_needed' => 'Not needed', 'stock_elsewhere' => 'Stock available elsewhere', 'budget' => 'Budget', 'other' => 'Other'])], null));
        })->all());
    }
}
