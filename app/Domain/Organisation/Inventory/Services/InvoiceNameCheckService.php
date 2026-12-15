<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * STK-65b (owner, 11 Dec 2026, inventory prototype review answer 4): a name printed on a supplier invoice that is not
 * saved for that supplier waits for the supplier manager, who saves it on one of the supplier's price list rows
 * (through SupplierTermsService, so its unique-name rule, history and audit apply) or marks it not needed.
 */
final class InvoiceNameCheckService
{
    public function __construct(private TransactionalActorAuthority $authority, private AuditRecorder $audit) {}

    /**
     * Called inside the recording transaction. A name already saved for this supplier, or already waiting, opens nothing.
     *
     * @param  list<array{name: string, sku_id: int}>  $typed
     */
    public function open(User $actor, int $supplierId, int $invoiceId, array $typed): int
    {
        $opened = 0;
        foreach ($typed as $line) {
            $key = Str::upper($line['name']);
            $known = DB::table('inventory_supplier_sku_terms')->where('organisation_id', $actor->organisation_id)->where('inventory_supplier_id', $supplierId)
                ->where('is_active', true)->whereRaw("upper(regexp_replace(supplier_invoice_name, '\\s+', ' ', 'g')) = ?", [$key])->exists();
            $waiting = DB::table('inventory_invoice_name_checks')->where('organisation_id', $actor->organisation_id)->where('supplier_id', $supplierId)
                ->where('status', 'waiting')->whereRaw("upper(regexp_replace(name, '\\s+', ' ', 'g')) = ?", [$key])->exists();
            if ($known || $waiting) {
                continue;
            }
            DB::table('inventory_invoice_name_checks')->insert([
                'public_id' => (string) Str::uuid(), 'organisation_id' => $actor->organisation_id, 'supplier_id' => $supplierId, 'supplier_invoice_id' => $invoiceId,
                'suggested_sku_id' => $line['sku_id'], 'name' => $line['name'], 'status' => 'waiting', 'recorded_by_user_id' => $actor->id,
                'lock_version' => 1, 'created_at' => now()->utc(), 'updated_at' => now()->utc(),
            ]);
            $opened++;
        }

        return $opened;
    }

    /**
     * Save the name on a price list row of the same supplier, or mark it not needed. A repeat of the same finished
     * decision (a double click or a retry) is accepted without a second change.
     *
     * @param  array<string, mixed>  $input
     */
    public function resolve(User $actor, string $publicId, string $decision, array $input): void
    {
        abort_unless(in_array($decision, ['saved', 'dismissed'], true), 404);
        $data = validator($input, [
            'expected_branch_id' => ['required', 'integer', 'min:1'], 'lock_version' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'], 'term_public_id' => $decision === 'saved' ? ['required', 'uuid'] : ['prohibited'],
        ])->validate();

        DB::transaction(function () use ($actor, $publicId, $decision, $data): void {
            $branch = $this->authority->branch($actor, $data['expected_branch_id']);
            // The organisation first, as SupplierTermsService does, so the two never wait on each other.
            Organisation::query()->whereKey($actor->organisation_id)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $actor = $this->authority->lock($actor, $branch, SupplierTermsService::PERMISSION);
            $check = DB::table('inventory_invoice_name_checks')->where('organisation_id', $actor->organisation_id)->where('public_id', $publicId)->lockForUpdate()->first();
            abort_if($check === null, 404);
            $term = null;
            if ($decision === 'saved') {
                $term = DB::table('inventory_supplier_sku_terms')->where('organisation_id', $actor->organisation_id)->where('public_id', strtolower((string) $data['term_public_id']))->lockForUpdate()->first();
                if ($term === null || (int) $term->inventory_supplier_id !== (int) $check->supplier_id || ! $term->is_active) {
                    throw ValidationException::withMessages(['term_public_id' => 'Choose an active price list row of this supplier.']);
                }
            }
            if ($check->status !== 'waiting') {
                if ($check->status === $decision && ($term === null || (int) $check->resolved_term_id === (int) $term->id)) {
                    return;
                }
                throw ValidationException::withMessages(['lock_version' => 'This name was already dealt with. Reload to see it.']);
            }
            if ((int) $check->lock_version !== (int) $data['lock_version']) {
                throw ValidationException::withMessages(['lock_version' => 'This name changed. Reload and try again.']);
            }
            if ($term !== null) {
                $this->saveOnRow($actor, $term, (string) $check->name, (int) $data['expected_branch_id'], (string) $data['idempotency_key']);
            }
            DB::table('inventory_invoice_name_checks')->where('id', $check->id)->update([
                'status' => $decision, 'resolved_by_user_id' => $actor->id, 'resolved_term_id' => $term?->id, 'resolved_at' => now()->utc(),
                'lock_version' => (int) $check->lock_version + 1, 'updated_at' => now()->utc(),
            ]);
            // Ids only: the name stays out of the audit.
            abort_if($this->audit->record('inventory.invoice_name_check.'.$decision, null, ['check_id' => (int) $check->id, 'supplier_id' => (int) $check->supplier_id,
                ...($term === null ? [] : ['term_id' => (int) $term->id])], $actor) === null, 503, 'The decision could not be saved, so nothing changed.');
        }, 3);
    }

    /** The row keeps every other field as it is; only the invoice name changes. */
    private function saveOnRow(User $actor, stdClass $term, string $name, int $branchId, string $key): void
    {
        app(SupplierTermsService::class)->update($actor, (string) $term->public_id, [
            'expected_branch_id' => $branchId, 'idempotency_key' => $key, 'lock_version' => (int) $term->lock_version, 'is_active' => true,
            'pack_description' => $term->pack_description, 'pack_quantity' => (string) $term->pack_quantity, 'lead_time_days' => (int) $term->lead_time_days,
            'minimum_order_packs' => $term->minimum_order_packs === null ? null : (int) $term->minimum_order_packs, 'is_preferred' => (bool) $term->is_preferred,
            'supplier_invoice_name' => $name,
        ]);
    }

    /**
     * The waiting names for the price list page, with the supplier's active rows to choose from.
     *
     * @return list<array<string, mixed>>
     */
    public function waiting(User $actor): array
    {
        if (! $actor->can(SupplierTermsService::PERMISSION)) {
            return [];
        }
        $checks = DB::table('inventory_invoice_name_checks as c')
            ->join('inventory_suppliers as sup', 'sup.id', '=', 'c.supplier_id')
            ->join('inventory_supplier_invoices as inv', 'inv.id', '=', 'c.supplier_invoice_id')
            ->join('inventory_skus as s', 's.id', '=', 'c.suggested_sku_id')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->where('c.organisation_id', $actor->organisation_id)->where('c.status', 'waiting')->orderBy('c.created_at')->limit(100)
            ->get(['c.public_id', 'c.name', 'c.lock_version', 'c.supplier_id', 'c.suggested_sku_id', 'c.created_at', 'sup.name as supplier', 'inv.invoice_number', 's.sku_code', 'i.generic_name as item']);
        $rows = DB::table('inventory_supplier_sku_terms as t')->join('inventory_skus as s', 's.id', '=', 't.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->where('t.organisation_id', $actor->organisation_id)->where('t.is_active', true)->whereIn('t.inventory_supplier_id', $checks->pluck('supplier_id')->all() ?: [0])
            ->orderBy('i.generic_name')->get(['t.public_id', 't.inventory_supplier_id', 't.inventory_sku_id', 't.supplier_invoice_name', 's.sku_code', 'i.generic_name'])->groupBy('inventory_supplier_id');

        return array_values($checks->map(fn (stdClass $check): array => [
            'publicId' => $check->public_id, 'name' => $check->name, 'lockVersion' => (int) $check->lock_version, 'supplier' => $check->supplier,
            'invoiceNumber' => $check->invoice_number, 'recordedAt' => (string) $check->created_at,
            'suggested' => ['item' => $check->item, 'sku' => $check->sku_code],
            'rows' => collect($rows->get($check->supplier_id, []))->map(fn (stdClass $row): array => [
                'publicId' => $row->public_id, 'item' => $row->generic_name, 'sku' => $row->sku_code, 'currentName' => $row->supplier_invoice_name,
                'suggested' => (int) $row->inventory_sku_id === (int) $check->suggested_sku_id,
            ])->values()->all(),
        ])->all());
    }
}
