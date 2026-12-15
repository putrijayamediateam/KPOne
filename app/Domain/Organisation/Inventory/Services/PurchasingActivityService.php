<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Models\StockRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): the counts in the strip under the Purchasing tabs, for the
 * active branch, read only and counts only (no money). Bill counts go only to the people who may see supplier bills
 * (the same rule as the bills page); the others get null and the strip leaves them out.
 *
 * Bills: matched or accepted, not paid and not held, split by due date (not yet due = more than 7 days away or no
 * terms; due soon = today to 7 days; overdue = before today), plus bills marked paid this month. Transfers waiting =
 * stock requests into or out of this branch that are requested, approved or on their way. Orders = purchase orders
 * for this branch approved this month, and how many of them are fully received or closed.
 */
final class PurchasingActivityService
{
    public const DUE_SOON_DAYS = 7;

    /** @return array<string, mixed> */
    public function summary(User $actor): array
    {
        $actor = $actor->fresh()?->load(['roles.permissions', 'permissions']);
        abort_unless($actor && $actor->is_active && $actor->can('inventory.view.branch'), 403);
        $branches = app(BranchAccessService::class);
        $branch = $branches->activeBranch($actor);
        abort_unless($branch && $branches->hasEffectiveAssignment($actor, $branch), 403);
        $organisationId = (int) $actor->organisation_id;
        $today = CarbonImmutable::now($branch->timezone);
        $monthStart = $today->startOfMonth();
        $locations = DB::table('inventory_locations')->where('organisation_id', $organisationId)->where('branch_id', $branch->id)->pluck('id')->all();

        $bills = null;
        if ($actor->canAny([SupplierInvoiceService::RECORD, SupplierInvoiceService::APPROVE, SupplierInvoiceService::VIEW])) {
            $paid = 'EXISTS (SELECT 1 FROM inventory_supplier_invoice_payments p WHERE p.supplier_invoice_id = i.id AND p.undone_at IS NULL)';
            $held = 'EXISTS (SELECT 1 FROM inventory_supplier_invoice_holds h WHERE h.supplier_invoice_id = i.id AND h.released_at IS NULL)';
            $soon = $today->addDays(self::DUE_SOON_DAYS)->toDateString();
            $row = DB::table('inventory_supplier_invoices as i')->where('i.organisation_id', $organisationId)->where('i.branch_id', $branch->id)
                ->whereIn('i.status', SupplierInvoiceService::PAYABLE)
                ->selectRaw("count(*) FILTER (WHERE NOT {$paid} AND NOT {$held} AND (i.due_date IS NULL OR i.due_date > ?)) AS not_due,
                    count(*) FILTER (WHERE NOT {$paid} AND NOT {$held} AND i.due_date BETWEEN ? AND ?) AS due_soon,
                    count(*) FILTER (WHERE NOT {$paid} AND NOT {$held} AND i.due_date < ?) AS overdue,
                    count(*) FILTER (WHERE EXISTS (SELECT 1 FROM inventory_supplier_invoice_payments p WHERE p.supplier_invoice_id = i.id AND p.undone_at IS NULL AND p.paid_on >= ?)) AS paid",
                    [$soon, $today->toDateString(), $soon, $today->toDateString(), $monthStart->toDateString()])
                ->first();
            $bills = ['notDue' => (int) $row?->not_due, 'dueSoon' => (int) $row?->due_soon, 'overdue' => (int) $row?->overdue, 'paidThisMonth' => (int) $row?->paid];
        }

        $transfers = $locations === [] ? 0 : DB::table('inventory_stock_requests')->where('organisation_id', $organisationId)
            ->whereIn('status', [StockRequest::STATUS_REQUESTED, StockRequest::STATUS_APPROVED, StockRequest::STATUS_DISPATCHED])
            ->where(fn ($q) => $q->whereIn('source_location_id', $locations)->orWhereIn('destination_location_id', $locations))->count();

        $orders = $locations === [] ? null : DB::table('inventory_purchase_orders')->where('organisation_id', $organisationId)
            ->whereIn('destination_location_id', $locations)->where('approved_at', '>=', $monthStart->utc())
            ->whereIn('status', [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED, PurchaseOrder::STATUS_FULLY_RECEIVED, PurchaseOrder::STATUS_CLOSED])
            ->selectRaw('count(*) AS total, count(*) FILTER (WHERE status IN (?, ?)) AS received', [PurchaseOrder::STATUS_FULLY_RECEIVED, PurchaseOrder::STATUS_CLOSED])
            ->first();

        return [
            'bills' => $bills,
            'dueSoonDays' => self::DUE_SOON_DAYS,
            'transfersWaiting' => $transfers,
            'orders' => ['received' => (int) $orders?->received, 'total' => (int) $orders?->total],
            'month' => $today->format('M Y'),
        ];
    }
}
