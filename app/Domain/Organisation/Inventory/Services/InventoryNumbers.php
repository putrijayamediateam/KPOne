<?php

namespace App\Domain\Organisation\Inventory\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Run test (owner, 21 Dec 2026): short running document numbers like the prototype, PO-2612-001, one series per
 * prefix, organisation and month (Kuala Lumpur time). Called inside the caller's transaction: a transaction-scoped
 * advisory lock serialises two people taking the next number at once, and the unique key on each column stays the
 * final guard. Older random numbers (PO-202612-8QCECULB) never match the series and stay as they are.
 */
final class InventoryNumbers
{
    /** Table and column for each prefix; only these are allowed, so no caller-supplied name reaches SQL. */
    private const SERIES = [
        'PO' => ['inventory_purchase_orders', 'order_number'],
        'SRN' => ['inventory_supplier_returns', 'return_number'],
        'SRG' => ['inventory_supplier_return_groups', 'group_number'],
        'RFQ' => ['inventory_rfqs', 'rfq_number'],
        'SR' => ['inventory_stock_requests', 'request_number'],
        'PR' => ['inventory_purchase_requests', 'request_number'],
        'TRU' => ['inventory_treatment_usages', 'usage_number'],
    ];

    public static function next(string $prefix, int $organisationId): string
    {
        [$table, $column] = self::SERIES[$prefix] ?? throw new LogicException("Unknown number series {$prefix}.");
        abort_unless(DB::transactionLevel() > 0, 500, 'A document number is taken inside its transaction.');
        $stem = $prefix.'-'.CarbonImmutable::now('Asia/Kuala_Lumpur')->format('ym').'-';
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["inventory-number:{$organisationId}:{$stem}"]);
        $last = DB::table($table)->where('organisation_id', $organisationId)->where($column, 'like', $stem.'%')
            ->whereRaw("{$column} ~ ?", ['^'.$stem.'[0-9]+$'])
            // The start is cast: a text bound to SUBSTRING ... FROM would be read as a pattern, not a position.
            ->selectRaw("MAX(CAST(SUBSTRING({$column} FROM CAST(? AS INTEGER)) AS INTEGER)) AS n", [strlen($stem) + 1])->value('n');

        return $stem.str_pad((string) ((int) $last + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Supplier codes run without a month: SUP-001, SUP-002. */
    public static function nextSupplierCode(int $organisationId): string
    {
        abort_unless(DB::transactionLevel() > 0, 500, 'A supplier code is taken inside its transaction.');
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["inventory-number:{$organisationId}:SUP"]);
        $last = DB::table('inventory_suppliers')->where('organisation_id', $organisationId)->whereRaw('code ~ ?', ['^SUP-[0-9]+$'])
            ->selectRaw('MAX(CAST(SUBSTRING(code FROM 5) AS INTEGER)) AS n')->value('n');

        return 'SUP-'.str_pad((string) ((int) $last + 1), 3, '0', STR_PAD_LEFT);
    }
}
