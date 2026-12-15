<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PKG-4b (owner, 14 Dec 2026): a Self-pay bill shows one line per complete package at the package price, its items
 * under it at RM 0.00, and any quantity beyond the package on a separate line at the item's own price. Each item
 * line keeps its own price reference and stores its share of the package price, for the reports (PKG-4c).
 */
return new class extends Migration
{
    private const OLD_SHAPE = "quantity>0 AND unit_price_sen BETWEEN 0 AND 999999999999 AND line_total_sen BETWEEN 0 AND 999999999999 AND line_total_sen=round(quantity*unit_price_sen) AND price_version>0 AND (
        (line_type='medicine' AND dispensary_item_id IS NOT NULL AND service_delivery_id IS NULL AND dispensary_service_line_id IS NULL AND consultation_checkout_id IS NULL)
        OR (line_type='service' AND dispensary_item_id IS NULL AND consultation_checkout_id IS NULL AND ((service_delivery_id IS NOT NULL) <> (dispensary_service_line_id IS NOT NULL)))
        OR (line_type='consultation' AND dispensary_item_id IS NULL AND service_delivery_id IS NULL AND dispensary_service_line_id IS NULL AND consultation_checkout_id IS NOT NULL))";

    private const NEW_SHAPE = "quantity>0 AND unit_price_sen BETWEEN 0 AND 999999999999 AND line_total_sen BETWEEN 0 AND 999999999999 AND line_total_sen=round(quantity*unit_price_sen) AND price_version>0 AND (
        (line_type='medicine' AND dispensary_item_id IS NOT NULL AND service_delivery_id IS NULL AND dispensary_service_line_id IS NULL AND consultation_checkout_id IS NULL)
        OR (line_type='service' AND dispensary_item_id IS NULL AND consultation_checkout_id IS NULL AND ((service_delivery_id IS NOT NULL) <> (dispensary_service_line_id IS NOT NULL)))
        OR (line_type='consultation' AND dispensary_item_id IS NULL AND service_delivery_id IS NULL AND dispensary_service_line_id IS NULL AND consultation_checkout_id IS NOT NULL AND catalogue_package_id IS NULL)
        OR (line_type='package' AND dispensary_item_id IS NULL AND service_delivery_id IS NULL AND dispensary_service_line_id IS NULL AND consultation_checkout_id IS NULL AND catalogue_package_id IS NOT NULL AND package_share_sen IS NULL AND quantity=1))
        AND (line_type='package' OR ((catalogue_package_id IS NULL) = (package_share_sen IS NULL) AND (catalogue_package_id IS NULL OR (unit_price_sen=0 AND package_share_sen BETWEEN 0 AND 999999999999))))";

    /**
     * Each pair is applied to the stored reconciliation function; every old text must be found the stated number of times.
     *
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private function patches(): array
    {
        $sum = fn (string $column): string => "(SELECT sum(x.quantity) FROM invoice_lines x WHERE x.invoice_id=l.invoice_id AND x.{$column}=l.{$column})";

        return [
            // An item inside a package is billed at RM 0.00 but still points to its own price entry.
            ['p.unit_price_sen<>l.unit_price_sen', "(p.unit_price_sen<>l.unit_price_sen AND NOT (l.line_type<>'package' AND l.catalogue_package_id IS NOT NULL AND l.unit_price_sen=0))", 1],
            // One fulfilment record may be billed on two lines: the part in the package and the extra part.
            ['sl.quantity_performed=l.quantity', 'sl.quantity_performed='.$sum('dispensary_service_line_id'), 1],
            ["l.source_key='dservice:'||sl.id::text", "l.source_key IN ('dservice:'||sl.id::text, 'dservice:'||sl.id::text||':extra')", 1],
            ['s.quantity_performed=l.quantity', 's.quantity_performed='.$sum('service_delivery_id'), 1],
            ["l.source_key='service:'||s.id::text", "l.source_key IN ('service:'||s.id::text, 'service:'||s.id::text||':extra')", 1],
            ['i.quantity_dispensed=l.quantity', 'i.quantity_dispensed='.$sum('dispensary_item_id'), 2],
            ["l.source_key='medicine:'||i.id::text", "l.source_key IN ('medicine:'||i.id::text, 'medicine:'||i.id::text||':extra')", 2],
            ["OR (l.line_type='consultation' AND", "OR (l.line_type='package' AND (l.quantity<>1 OR d.catalogue_package_id IS DISTINCT FROM l.catalogue_package_id OR l.source_key<>'package:'||l.catalogue_package_id::text
            OR NOT EXISTS (SELECT 1 FROM visits v WHERE v.id=inv.visit_id AND v.coverage_type='self_pay')
            OR l.line_total_sen<>(SELECT coalesce(sum(x.package_share_sen),0) FROM invoice_lines x WHERE x.invoice_id=l.invoice_id AND x.line_type<>'package' AND x.catalogue_package_id=l.catalogue_package_id)))
        OR (l.line_type<>'package' AND l.catalogue_package_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM invoice_lines x WHERE x.invoice_id=l.invoice_id AND x.line_type='package' AND x.catalogue_package_id=l.catalogue_package_id))
        OR (l.line_type='consultation' AND", 1],
        ];
    }

    public function up(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table): void {
            $table->foreignId('catalogue_package_id')->nullable()->constrained('catalogue_packages')->restrictOnDelete();
            $table->bigInteger('package_share_sen')->nullable();
            $table->index('catalogue_package_id');
        });
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('ALTER TABLE invoice_lines DROP CONSTRAINT invoice_line_shape');
        DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_line_shape CHECK ('.self::NEW_SHAPE.')');
        $this->patchFunction(false);
    }

    public function down(): void
    {
        if (DB::table('invoice_lines')->whereNotNull('catalogue_package_id')->exists()) {
            throw new RuntimeException('Invoice lines carry packages; this migration cannot be rolled back.');
        }
        if (DB::getDriverName() === 'pgsql') {
            $this->patchFunction(true);
            DB::statement('ALTER TABLE invoice_lines DROP CONSTRAINT invoice_line_shape');
            DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_line_shape CHECK ('.self::OLD_SHAPE.')');
        }
        Schema::table('invoice_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('catalogue_package_id');
            $table->dropColumn('package_share_sen');
        });
    }

    private function patchFunction(bool $reverse): void
    {
        $source = (string) DB::selectOne("SELECT prosrc FROM pg_proc WHERE proname = 'kpone_billing_check_invoice'")->prosrc;
        foreach ($reverse ? array_reverse($this->patches()) : $this->patches() as [$old, $new, $count]) {
            [$from, $to] = $reverse ? [$new, $old] : [$old, $new];
            if (substr_count($source, $from) !== $count) {
                throw new RuntimeException('The invoice reconciliation function has an unexpected shape; the package rule was not applied.');
            }
            $source = str_replace($from, $to, $source);
        }
        // the function body is the stored definition with verified substitutions, so it is not a literal
        // @phpstan-ignore argument.type
        DB::unprepared('CREATE OR REPLACE FUNCTION kpone_billing_check_invoice(invoice_key bigint) RETURNS void LANGUAGE plpgsql AS $kpone$'.$source.'$kpone$');
    }
};
