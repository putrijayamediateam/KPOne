<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * PKG-2 (owner, 14 Dec 2026; PACKAGE-DESIGN.md): a package's one price is published like every other catalogue price,
 * so each package gets a Charge Definition of type "package". Self-pay only; Panel prices never apply to packages.
 */
return new class extends Migration
{
    private const OLD_SHAPE = "((type='consultation' AND medicine_catalogue_item_id IS NULL AND clinical_service_catalogue_item_id IS NULL AND source_key='consultation') OR (type='medicine' AND medicine_catalogue_item_id IS NOT NULL AND clinical_service_catalogue_item_id IS NULL AND source_key='medicine:'||medicine_catalogue_item_id::text) OR (type='service' AND clinical_service_catalogue_item_id IS NOT NULL AND medicine_catalogue_item_id IS NULL AND source_key='service:'||clinical_service_catalogue_item_id::text))";

    public function up(): void
    {
        Schema::table('charge_definitions', function (Blueprint $table): void {
            $table->foreignId('catalogue_package_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE charge_definitions DROP CONSTRAINT charge_source_shape');
        DB::statement("ALTER TABLE charge_definitions ADD CONSTRAINT charge_source_shape CHECK (
            (type IN ('consultation','medicine','service') AND catalogue_package_id IS NULL AND ".self::OLD_SHAPE.")
            OR (type = 'package' AND catalogue_package_id IS NOT NULL AND medicine_catalogue_item_id IS NULL
                AND clinical_service_catalogue_item_id IS NULL AND source_key = 'package:' || catalogue_package_id::text))");

        foreach (DB::table('catalogue_packages')->orderBy('id')->get() as $package) {
            DB::table('charge_definitions')->insert([
                'public_id' => (string) Str::uuid(), 'organisation_id' => $package->organisation_id, 'code' => $package->code,
                'type' => 'package', 'display_name' => $package->display_name, 'unit' => 'package',
                'catalogue_package_id' => $package->id, 'source_key' => 'package:'.$package->id, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (DB::table('charge_definitions')->where('type', 'package')->exists()) {
            throw new RuntimeException('Package charges have price history and are retained; this migration cannot be rolled back.');
        }
        DB::statement('ALTER TABLE charge_definitions DROP CONSTRAINT charge_source_shape');
        DB::statement('ALTER TABLE charge_definitions ADD CONSTRAINT charge_source_shape CHECK '.self::OLD_SHAPE);
        Schema::table('charge_definitions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('catalogue_package_id');
        });
    }
};
