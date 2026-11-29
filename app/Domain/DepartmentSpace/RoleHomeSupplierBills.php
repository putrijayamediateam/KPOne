<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\SupplierInvoiceService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Clean Look role home for the Account Assistant (and anyone else who records supplier bills): "Supplier bills", the bills recorded at the
 * active branch that are waiting for approval, with the page that lists them. A count only: no supplier name, invoice number or amount.
 * Needs `inventory.supplier_invoices.record.branch` and an active branch. Read only, never cached.
 */
final class RoleHomeSupplierBills
{
    public function __construct(private BranchAccessService $branches) {}

    /**
     * @return array{branchName: string, waiting: int, href: string}|null
     */
    public function for(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null || ! $actor->can(SupplierInvoiceService::RECORD)) {
            return null;
        }

        return [
            'branchName' => $branch->name,
            'waiting' => (int) DB::table('inventory_supplier_invoices')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->where('status', 'waiting')->count(),
            'href' => route('inventory.supplier-invoices', absolute: false),
        ];
    }
}
